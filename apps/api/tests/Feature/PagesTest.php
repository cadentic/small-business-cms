<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PagesTest extends TestCase
{
    public function test_home_redirects_to_the_main_landing_page(): void
    {
        $this->get('/')->assertRedirect('/client_main/client_main_content');
    }

    public static function publicPages(): array
    {
        return [
            ['/client_main/client_main_content'],
            ['/client_inner/inner'],
            ['/client_inner2/inner2'],
            ['/client_inner3/inner3'],
            ['/client_inner4/inner4'],
            ['/client_innerblank/innerblank'],
            ['/client_innerblank2/innerblank2'],
            ['/login'],
            ['/employeeregistration'],
            ['/businessregistration'],
            ['/businessproject'],
            ['/employeeproject'],
            ['/enquiry'],
            ['/contact'],
            ['/contact-us'],
            ['/searchfaq'],
            ['/forgot-password'],
            ['/download'],
            ['/whatsapp'],
            ['/up'],
        ];
    }

    #[DataProvider('publicPages')]
    public function test_public_pages_load(string $url): void
    {
        $this->get($url)->assertOk();
    }

    public function test_pages_load_the_vite_bundle(): void
    {
        $this->get('/client_main/client_main_content')
            ->assertOk()
            ->assertSee('/build/assets/', false);
    }

    public function test_public_json_endpoints_return_json(): void
    {
        $this->get('/import_menu')->assertOk()->assertHeader('Content-Type', 'application/json');
        $this->get('/import_client_main')->assertOk();
        $this->getJson('/transaction-history')->assertOk();
    }

    public function test_file_names_with_path_characters_are_rejected(): void
    {
        $this->get('/client_main/..%2F..%2F.env')->assertNotFound();
        $this->get('/client_inner/a.b')->assertNotFound();
    }
}
