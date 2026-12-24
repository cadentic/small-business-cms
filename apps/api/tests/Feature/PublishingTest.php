<?php

namespace Tests\Feature;

use App\Builder\PageBuilder;
use App\Support\JsonStore;
use Tests\TestCase;

class PublishingTest extends TestCase
{
    private string $base = '/api/builder/pages/inner/about';

    protected function setUp(): void
    {
        parent::setUp();

        $builder = app(PageBuilder::class);
        $builder->saveTemplate('inner', ['name' => 'Inner page', 'sections' => [
            ['key' => 'section1', 'type' => 'hero', 'props' => ['title' => 'Welcome']],
        ]]);
        $this->asStaff('editor')->postJson('/api/builder/pages/inner', ['name' => 'about', 'title' => 'About'])->assertCreated();
    }

    private function raw(): array
    {
        return $this->asStaff('editor')->getJson("{$this->base}?format=raw")->assertOk()->json();
    }

    private function visitorTitle(): ?string
    {
        $this->flushSession();
        $response = $this->getJson($this->base);

        return $response->status() === 200 ? $response->json('sections.0.props.title') : null;
    }

    private function editTitle(string $title): array
    {
        $page = $this->raw();
        $uid = $page['sections'][0]['uid'];

        return $this->asStaff('editor')->putJson("{$this->base}/sections/{$uid}", ['props' => ['title' => $title], 'revision' => $page['revision']])->assertOk()->json();
    }

    public function test_edits_go_live_only_when_published(): void
    {
        $this->assertNull($this->visitorTitle());

        $this->asStaff('editor')->postJson("{$this->base}/publish")->assertOk();
        $this->assertSame('Welcome', $this->visitorTitle());
        $this->assertSame('published', $this->raw()['status']);

        $this->editTitle('Hello again');
        $this->assertSame('changed', $this->raw()['status']);
        $this->assertSame('Welcome', $this->visitorTitle());
        $this->assertSame('Hello again', $this->asStaff('editor')->getJson("{$this->base}?preview=1")->json('sections.0.props.title'));

        $this->asStaff('editor')->postJson("{$this->base}/publish")->assertOk();
        $this->assertSame('Hello again', $this->visitorTitle());
        $this->assertSame('published', $this->raw()['status']);
    }

    public function test_publishing_needs_the_publish_permission(): void
    {
        $this->asStaff('support')->postJson("{$this->base}/publish")->assertForbidden();
        $this->flushSession();
        $this->postJson("{$this->base}/publish")->assertForbidden();
    }

    public function test_a_stale_save_is_refused(): void
    {
        $page = $this->raw();
        $uid = $page['sections'][0]['uid'];

        // Two editors open the page at the same revision; the first save wins, the second is refused.
        $this->asStaff('editor')->putJson("{$this->base}/sections/{$uid}", ['props' => ['title' => 'First'], 'revision' => $page['revision']])->assertOk();
        $this->asStaff('admin')->putJson("{$this->base}/sections/{$uid}", ['props' => ['title' => 'Second'], 'revision' => $page['revision']])
            ->assertStatus(409)
            ->assertJsonPath('revision', $page['revision'] + 1)
            ->assertJsonPath('updated_by', 'editor@example.com');

        $this->assertSame('First', $this->raw()['sections'][0]['props']['title']);
        $this->asStaff('admin')->putJson("{$this->base}/order", ['order' => [$uid], 'revision' => $page['revision']])->assertStatus(409);
    }

    public function test_history_keeps_published_versions_and_restores_one(): void
    {
        config(['cms.page_history' => 3]);

        foreach (['One', 'Two', 'Three', 'Four'] as $title) {
            $this->editTitle($title);
            $this->asStaff('editor')->postJson("{$this->base}/publish")->assertOk();
            usleep(2000);
        }

        $history = $this->asStaff('editor')->getJson("{$this->base}/history")->assertOk()->assertJsonCount(3)->json();
        $this->assertSame('editor@example.com', $history[0]['published_by']);

        // The oldest kept version is "Two"; restoring it changes the working copy only.
        $this->asStaff('editor')->postJson("{$this->base}/restore/{$history[2]['id']}", ['revision' => $this->raw()['revision']])->assertOk();
        $this->assertSame('Two', $this->raw()['sections'][0]['props']['title']);
        $this->assertSame('changed', $this->raw()['status']);
        $this->assertSame('Four', $this->visitorTitle());

        $this->asStaff('editor')->postJson("{$this->base}/restore/20990101-000000-000000")->assertNotFound();
    }

    public function test_unpublished_edits_can_be_thrown_away(): void
    {
        $this->asStaff('editor')->postJson("{$this->base}/discard")->assertStatus(422);
        $this->asStaff('editor')->postJson("{$this->base}/publish")->assertOk();

        $this->editTitle('Oops');
        $this->asStaff('editor')->postJson("{$this->base}/discard")->assertOk();

        $this->assertSame('Welcome', $this->raw()['sections'][0]['props']['title']);
        $this->assertSame('published', $this->raw()['status']);
    }

    public function test_a_page_can_be_taken_off_the_site(): void
    {
        $this->asStaff('editor')->postJson("{$this->base}/publish")->assertOk();
        $this->asStaff('editor')->postJson("{$this->base}/unpublish")->assertOk();

        $this->assertNull($this->visitorTitle());
        $this->assertSame('draft', $this->raw()['status']);
        $this->asStaff('editor')->getJson("{$this->base}/history")->assertJsonCount(1);
    }

    public function test_pages_saved_before_publishing_existed_stay_live(): void
    {
        $builder = app(PageBuilder::class);
        JsonStore::writePretty($builder->root('pages/inner/legacy.json'), [
            'template' => 'inner', 'name' => 'legacy', 'title' => 'Old page', 'status' => 'published', 'seo' => [],
            'sections' => [['uid' => 'a1', 'type' => 'hero', 'props' => ['title' => 'Still here']]],
        ]);
        JsonStore::writePretty($builder->root('pages/inner/hidden.json'), [
            'template' => 'inner', 'name' => 'hidden', 'title' => 'Old draft', 'status' => 'draft', 'seo' => [],
            'sections' => [['uid' => 'b1', 'type' => 'hero', 'props' => ['title' => 'Secret']]],
        ]);

        $this->flushSession();
        $this->getJson('/api/builder/pages/inner/legacy')->assertOk()->assertJsonPath('sections.0.props.title', 'Still here');
        $this->getJson('/api/builder/pages/inner/hidden')->assertNotFound();
        $this->assertSame(['legacy'], array_column($this->getJson('/api/builder/pages')->json(), 'name'));
    }
}
