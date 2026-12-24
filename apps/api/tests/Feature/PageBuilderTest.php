<?php

namespace Tests\Feature;

use App\Builder\PageBuilder;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PageBuilderTest extends TestCase
{
    private string $public;

    protected function setUp(): void
    {
        parent::setUp();

        // A throw-away public folder holding one template, one page and one old-layout page file.
        $this->public = $this->privateRoot.'/public';
        File::ensureDirectoryExists($this->public.'/json/inner');
        $this->app->usePublicPath($this->public);

        $builder = app(PageBuilder::class);
        $footer = $builder->addLibrarySection('Footer', 'footer', ['copyright' => '2026 Cadentic']);
        $builder->saveTemplate('inner', ['name' => 'Inner page', 'sections' => [
            ['key' => 'section1', 'type' => 'hero', 'props' => ['title' => 'Welcome']],
            ['key' => 'section2', 'type' => 'text', 'props' => ['body' => 'About us']],
            ['key' => 'footer', 'ref' => $footer['id']],
        ]]);
    }

    private function page(string $name = 'about'): array
    {
        return $this->getJson("/api/builder/pages/inner/{$name}?format=raw")->assertOk()->json();
    }

    public function test_new_page_starts_from_its_template(): void
    {
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'about', 'title' => 'About'])->assertCreated();
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'services'])->assertCreated();

        foreach (['about', 'services'] as $name) {
            $page = $this->page($name);
            $this->assertSame(['section1', 'section2', 'footer'], array_column($page['sections'], 'key'));
            $this->assertSame('footer', $page['sections'][2]['ref']);
        }

        // Each page gets its own section ids.
        $this->assertNotEquals(array_column($this->page('about')['sections'], 'uid'), array_column($this->page('services')['sections'], 'uid'));

        // The current site's page file is written in its old layout.
        $legacy = json_decode(file_get_contents($this->public.'/json/inner/about.json'), true);
        $this->assertSame(['section1', 'section2', 'footer'], array_keys($legacy));
        $this->assertSame('2026 Cadentic', $legacy['footer']['copyright']);
    }

    public function test_page_names_must_be_unique_and_safe(): void
    {
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'about'])->assertCreated();
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'about'])->assertStatus(422);
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => '../x'])->assertStatus(422);
    }

    public function test_sections_can_be_reordered(): void
    {
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'about'])->assertCreated();
        $uids = array_column($this->page()['sections'], 'uid');
        $new = [$uids[1], $uids[0], $uids[2]];

        $this->asAdmin()->putJson('/api/builder/pages/inner/about/order', ['order' => $new])->assertOk();

        $this->assertSame($new, array_column($this->page()['sections'], 'uid'));
        $legacy = json_decode(file_get_contents($this->public.'/json/inner/about.json'), true);
        $this->assertSame(['section2', 'section1', 'footer'], array_keys($legacy));
    }

    public function test_reorder_must_list_every_section_once(): void
    {
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'about'])->assertCreated();
        $uids = array_column($this->page()['sections'], 'uid');

        $this->asAdmin()->putJson('/api/builder/pages/inner/about/order', ['order' => [$uids[0], $uids[0], $uids[2]]])->assertStatus(422);
        $this->asAdmin()->putJson('/api/builder/pages/inner/about/order', ['order' => [$uids[0]]])->assertStatus(422);
    }

    public function test_editing_a_shared_section_changes_every_page_using_it(): void
    {
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'about'])->assertCreated();
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'services'])->assertCreated();

        $this->asAdmin()->putJson('/api/builder/sections/footer', ['props' => ['copyright' => '2027 Cadentic']])->assertOk();

        foreach (['about', 'services'] as $name) {
            $resolved = $this->getJson("/api/builder/pages/inner/{$name}")->json();
            $this->assertSame('2027 Cadentic', $resolved['sections'][2]['props']['copyright']);
            $legacy = json_decode(file_get_contents($this->public."/json/inner/{$name}.json"), true);
            $this->assertSame('2027 Cadentic', $legacy['footer']['copyright']);
        }

        $this->getJson('/api/builder/sections/footer/usage')->assertJsonCount(2);
    }

    public function test_a_shared_section_in_use_cannot_be_deleted(): void
    {
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'about'])->assertCreated();

        $this->asAdmin()->deleteJson('/api/builder/sections/footer')->assertStatus(422);
    }

    public function test_a_copied_section_is_edited_on_one_page_only(): void
    {
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'about'])->assertCreated();
        $copy = $this->asAdmin()->postJson('/api/builder/pages/inner/about/sections', ['copy_of' => 'footer', 'position' => 0])
            ->assertCreated()->json();

        $this->asAdmin()->putJson("/api/builder/pages/inner/about/sections/{$copy['uid']}", ['props' => ['copyright' => 'Only here']])->assertOk();

        $sections = $this->page()['sections'];
        $this->assertSame($copy['uid'], $sections[0]['uid']);
        $this->assertSame('Only here', $sections[0]['props']['copyright']);
        $this->assertSame('footer', $sections[0]['copied_from']);
        $this->assertSame('2026 Cadentic', $this->getJson('/api/builder/sections')->json('0.props.copyright'));
    }

    public function test_linked_sections_are_edited_in_the_library_or_detached_first(): void
    {
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'about'])->assertCreated();
        $footerUid = $this->page()['sections'][2]['uid'];

        $this->asAdmin()->putJson("/api/builder/pages/inner/about/sections/{$footerUid}", ['props' => []])->assertStatus(422);

        $this->asAdmin()->postJson("/api/builder/pages/inner/about/sections/{$footerUid}/detach")->assertOk()
            ->assertJson(['type' => 'footer', 'copied_from' => 'footer']);
        $this->asAdmin()->putJson("/api/builder/pages/inner/about/sections/{$footerUid}", ['props' => ['copyright' => 'Mine']])->assertOk();

        $this->getJson('/api/builder/sections/footer/usage')->assertJsonCount(0);
    }

    public function test_a_page_section_can_be_shared_and_reused_on_another_page(): void
    {
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'about'])->assertCreated();
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'services'])->assertCreated();
        $heroUid = $this->page()['sections'][0]['uid'];

        $shared = $this->asAdmin()->postJson("/api/builder/pages/inner/about/sections/{$heroUid}/share", ['name' => 'Welcome hero'])
            ->assertCreated()->json();

        $this->asAdmin()->postJson('/api/builder/pages/inner/services/sections', ['ref' => $shared['id']])->assertCreated();

        $this->assertSame($shared['id'], $this->page()['sections'][0]['ref']);
        $this->assertSame($shared['id'], end($this->page('services')['sections'])['ref']);
        $this->getJson("/api/builder/sections/{$shared['id']}/usage")->assertJsonCount(2);
    }

    public function test_sections_can_be_added_and_removed(): void
    {
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'about'])->assertCreated();
        $added = $this->asAdmin()->postJson('/api/builder/pages/inner/about/sections', ['type' => 'faq', 'props' => ['items' => []], 'position' => 1])
            ->assertCreated()->json();

        $this->assertSame($added['uid'], $this->page()['sections'][1]['uid']);

        $this->asAdmin()->deleteJson("/api/builder/pages/inner/about/sections/{$added['uid']}")->assertNoContent();
        $this->assertCount(3, $this->page()['sections']);
    }

    public function test_page_seo_fields_are_saved_and_checked(): void
    {
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'about'])->assertCreated();

        $this->asAdmin()->putJson('/api/builder/pages/inner/about', ['seo' => [
            'title' => 'About Cadentic',
            'description' => 'Who we are',
            'image' => '/images/share.jpg',
            'faq' => [['question' => 'Where are you?', 'answer' => 'Bangalore'], ['question' => '']],
        ]])->assertOk()->assertJsonPath('seo.faq.0.answer', 'Bangalore')->assertJsonCount(1, 'seo.faq');

        $this->asAdmin()->putJson('/api/builder/pages/inner/about', ['seo' => ['image' => 'javascript:alert(1)']])->assertStatus(422);
    }

    public function test_draft_pages_are_hidden_from_visitors(): void
    {
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'about'])->assertCreated();
        $this->asAdmin()->putJson('/api/builder/pages/inner/about', ['status' => 'draft'])->assertOk();

        $this->flushSession();
        $this->getJson('/api/builder/pages/inner/about')->assertNotFound();
        $this->getJson('/api/builder/pages')->assertJsonCount(0);
        $this->asAdmin()->getJson('/api/builder/pages/inner/about')->assertOk();
    }

    public function test_writes_need_an_admin(): void
    {
        $this->postJson('/api/builder/pages/inner', ['name' => 'about'])->assertForbidden();
        $this->putJson('/api/builder/sections/footer', ['props' => []])->assertForbidden();
        $this->withSession(['role' => 'employee'])->postJson('/api/builder/sections', ['name' => 'x', 'type' => 'x', 'props' => []])->assertForbidden();
    }

    public function test_old_admin_form_saves_are_brought_into_the_builder(): void
    {
        $this->asAdmin()->postJson('/api/builder/pages/inner', ['name' => 'about'])->assertCreated();
        $before = $this->page()['sections'];

        // What the old landing-page form does: rewrite the page file in the old layout.
        $legacy = json_decode(file_get_contents($this->public.'/json/inner/about.json'), true);
        $legacy['section1']['title'] = 'Edited in the old form';
        file_put_contents($this->public.'/json/inner/about.json', json_encode($legacy));

        app(PageBuilder::class)->importLegacy('inner', 'about');

        $after = $this->page()['sections'];
        $this->assertSame(array_column($before, 'uid'), array_column($after, 'uid'));
        $this->assertSame('Edited in the old form', $after[0]['props']['title']);
        $this->assertSame('footer', $after[2]['ref']);
    }

    public function test_site_seo_defaults_are_saved(): void
    {
        $this->asAdmin()->putJson('/api/builder/site', [
            'name' => 'Cadentic', 'url' => 'https://cadentic.example', 'description' => 'Small business services',
            'organization' => ['name' => 'Cadentic', 'same_as' => ['https://www.linkedin.com/company/cadentic/']],
        ])->assertOk();

        $this->getJson('/api/builder/site')->assertJsonPath('organization.same_as.0', 'https://www.linkedin.com/company/cadentic/');
    }

    public function test_main_pages_keep_their_on_screen_order_in_the_old_layout(): void
    {
        File::ensureDirectoryExists($this->public.'/json/client_main');
        // The old main page orders sections by "id": header 1, crt 2, banner 3.
        file_put_contents($this->public.'/json/client_main/home.json', json_encode([
            'header' => ['id' => 1], 'banner' => ['id' => 3, 'title' => 'Hi'], 'crt' => ['id' => 2],
        ]));

        $builder = app(PageBuilder::class);
        $builder->saveTemplate('main', ['sections' => []]);
        $builder->importLegacy('main', 'home');
        $this->assertSame(['header', 'crt', 'banner'], array_column($this->getJson('/api/builder/pages/main/home?format=raw')->json('sections'), 'key'));

        // Move the banner to the top; the old layout's ids follow.
        $uids = array_column($builder->readPage('main', 'home')['sections'], 'uid');
        $this->asAdmin()->putJson('/api/builder/pages/main/home/order', ['order' => [$uids[2], $uids[0], $uids[1]]])->assertOk();

        $legacy = json_decode(file_get_contents($this->public.'/json/client_main/home.json'), true);
        $this->assertSame(['banner' => 1, 'header' => 2, 'crt' => 3], array_map(fn ($s) => $s['id'], $legacy));
    }

    public function test_me_reports_the_signed_in_role(): void
    {
        $this->getJson('/api/builder/me')->assertExactJson(['role' => null, 'name' => null]);
        $this->asAdmin()->getJson('/api/builder/me')->assertJson(['role' => 'admin']);
    }

    public function test_admins_can_list_registrations_without_passwords(): void
    {
        \App\Support\JsonStore::write(\App\Support\JsonStore::privatePath('businessregistration/user.json'), [
            ['id' => 1, 'name' => 'B', 'email' => 'b@example.com', 'password' => 'hash', 'validated' => false],
        ]);

        $this->getJson('/api/builder/registrations')->assertForbidden();
        $this->asAdmin()->getJson('/api/builder/registrations')
            ->assertOk()
            ->assertJsonPath('business.0.email', 'b@example.com')
            ->assertJsonMissingPath('business.0.password')
            ->assertJsonCount(0, 'employee');
    }
}
