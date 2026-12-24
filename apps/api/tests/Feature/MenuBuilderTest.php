<?php

namespace Tests\Feature;

use App\Builder\Legacy;
use App\Builder\MenuBuilder;
use App\Builder\PageBuilder;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MenuBuilderTest extends TestCase
{
    private string $public;

    protected function setUp(): void
    {
        parent::setUp();

        $this->public = $this->privateRoot.'/public';
        File::ensureDirectoryExists($this->public.'/json');
        $this->app->usePublicPath($this->public);

        // A menu file in the old CMS layout, as the importer reads it.
        Legacy::$from = $this->privateRoot.'/legacy';
        File::ensureDirectoryExists($this->privateRoot.'/legacy/json');
        file_put_contents($this->privateRoot.'/legacy/json/toolbar_menu.json', json_encode([
            ['key' => 1, 'main_title' => 'Partner assistance', 'sub_menu' => [
                ['key' => 1, 'sub_menu_item_title' => 'Search Answers', 'pathname' => '/searchfaq'],
                ['key' => 2, 'sub_menu_item_title' => 'Contact us', 'pathname' => '/contact-us'],
            ]],
            ['key' => 2, 'main_title' => 'Billing', 'sub_menu' => []],
        ]));

        app(MenuBuilder::class)->importLegacy('toolbar');
    }

    protected function tearDown(): void
    {
        Legacy::$from = null;

        parent::tearDown();
    }

    private function menu(): array
    {
        return $this->getJson('/api/builder/menus/toolbar?format=raw')->assertOk()->json();
    }

    public function test_import_reads_the_old_layout(): void
    {
        $menu = $this->menu();

        $this->assertSame(['Partner assistance', 'Billing'], array_column($menu['items'], 'label'));
        $this->assertSame('/searchfaq', $menu['items'][0]['children'][0]['link']['url']);
    }

    public function test_save_keeps_the_menu_as_saved(): void
    {
        $menu = $this->menu();
        $this->asAdmin()->putJson('/api/builder/menus/toolbar', $menu)->assertOk();

        $this->assertSame(array_column($menu['items'], 'uid'), array_column($this->menu()['items'], 'uid'));
        $this->assertFileDoesNotExist($this->public.'/json/toolbar_menu.json');
    }

    public function test_items_can_be_moved_and_nested(): void
    {
        $menu = $this->menu();
        $contact = $menu['items'][0]['children'][1]['uid'];
        $billing = $menu['items'][1]['uid'];

        // Drag "Contact us" under "Billing".
        $this->asAdmin()->postJson('/api/builder/menus/toolbar/move', ['uid' => $contact, 'parent' => $billing, 'position' => 0])->assertOk();
        // Drag "Billing" to the top.
        $this->asAdmin()->postJson('/api/builder/menus/toolbar/move', ['uid' => $billing, 'parent' => null, 'position' => 0])->assertOk();

        $menu = $this->menu();
        $this->assertSame(['Billing', 'Partner assistance'], array_column($menu['items'], 'label'));
        $this->assertSame(['Contact us'], array_column($menu['items'][0]['children'], 'label'));
        $this->assertSame(['Search Answers'], array_column($menu['items'][1]['children'], 'label'));
        $this->assertSame('/contact-us', $menu['items'][0]['children'][0]['link']['url']);
    }

    public function test_an_item_cannot_be_moved_inside_itself(): void
    {
        $menu = $this->menu();
        $parent = $menu['items'][0]['uid'];
        $child = $menu['items'][0]['children'][0]['uid'];

        $this->asAdmin()->postJson('/api/builder/menus/toolbar/move', ['uid' => $parent, 'parent' => $child, 'position' => 0])->assertStatus(422);
    }

    public function test_items_can_link_to_builder_pages(): void
    {
        $pages = app(PageBuilder::class);
        $pages->saveTemplate('inner', ['sections' => [['key' => 'section1', 'type' => 'hero', 'props' => []]]]);
        $pages->createPage('inner', 'about');

        $menu = $this->menu();
        $menu['items'][1]['children'][] = ['label' => 'About', 'link' => ['type' => 'page', 'template' => 'inner', 'name' => 'about']];
        $menu['items'][1]['children'][] = ['label' => 'Gone', 'link' => ['type' => 'page', 'template' => 'inner', 'name' => 'missing']];

        $this->asAdmin()->putJson('/api/builder/menus/toolbar', $menu)->assertOk();

        $resolved = $this->getJson('/api/builder/menus/toolbar')->json('items.1.children');
        $this->assertSame('/client_inner/about', $resolved[0]['url']);
        $this->assertArrayNotHasKey('missing_page', $resolved[0]);
        $this->assertTrue($resolved[1]['missing_page']);
    }

    public function test_unsafe_links_are_refused(): void
    {
        $menu = $this->menu();
        $menu['items'][0]['link'] = ['type' => 'url', 'url' => 'javascript:alert(1)'];

        $this->asAdmin()->putJson('/api/builder/menus/toolbar', $menu)->assertStatus(422);
    }

    public function test_menu_writes_need_an_admin(): void
    {
        $this->putJson('/api/builder/menus/toolbar', $this->menu())->assertForbidden();
    }
}
