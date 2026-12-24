<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Laravel only answers the JSON API, form posts and files; the Nuxt app renders every page.
 */
class PagesTest extends TestCase
{
    public function test_health_check_answers(): void
    {
        $this->get('/up')->assertOk();
    }

    public static function oldScreens(): array
    {
        return [
            ['/client_main/client_main_content'],
            ['/client_inner/inner'],
            ['/login'],
            ['/employeeregistration'],
            ['/enquiry'],
            ['/contact-us'],
            ['/admin'],
            ['/admin/formA/client_main_content'],
            ['/employee'],
            ['/import_menu'],
            ['/import_client_main'],
            ['/transaction-history'],
        ];
    }

    #[DataProvider('oldScreens')]
    public function test_old_server_rendered_screens_are_gone(string $url): void
    {
        // 405 where the address still takes the form's POST.
        $this->assertContains($this->get($url)->status(), [404, 405]);
    }

    public function test_builder_content_is_served_as_json(): void
    {
        $this->useShippedContent();

        $this->getJson('/api/builder/pages')->assertOk()->assertJsonStructure([['template', 'name', 'title']]);
        $this->getJson('/api/builder/pages/main/client_main_content')->assertOk()->assertJsonStructure(['sections']);
        $this->getJson('/api/builder/menus/main')->assertOk()->assertJsonStructure(['items']);
        $this->getJson('/api/builder/site')->assertOk()->assertJsonStructure(['name', 'url']);
    }

    public function test_page_names_with_path_characters_are_rejected(): void
    {
        $this->getJson('/api/builder/pages/inner/..%2F..%2F.env')->assertNotFound();
        $this->getJson('/api/builder/pages/inner/a.b')->assertNotFound();
    }
}
