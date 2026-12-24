<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    public static function adminGetRoutes(): array
    {
        return [
            ['/admin'],
            ['/admin/dashboard'],
            ['/admin/formA/client_main_content'],
            ['/admin/innerForm/inner'],
            ['/businessregistration/validate/1'],
            ['/employeeregistration/validate/1'],
            ['/businessregistration/show/1'],
            ['/employeeregistration/show/1'],
        ];
    }

    #[DataProvider('adminGetRoutes')]
    public function test_admin_pages_need_an_admin_session(string $url): void
    {
        $this->get($url)->assertRedirect('/login');
        $this->withSession(['role' => 'employee'])->get($url)->assertRedirect('/login');
    }

    public static function adminPostRoutes(): array
    {
        return [
            ['/export_menu'],
            ['/product/add'],
            ['/save-to-json'],
            ['/admin/formA/client_main_content'],
        ];
    }

    #[DataProvider('adminPostRoutes')]
    public function test_admin_writes_need_an_admin_session(string $url): void
    {
        $this->post($url, [])->assertForbidden();
    }

    public function test_admin_can_open_the_dashboard(): void
    {
        $this->asAdmin()->get('/admin')->assertOk();
    }

    public function test_invoices_and_products_need_a_signed_in_user(): void
    {
        $this->getJson('/invoices/all')->assertForbidden();
        $this->getJson('/products/all')->assertForbidden();
        $this->postJson('/invoice/create', ['data' => ['a' => 1]])->assertForbidden();

        $this->withSession(['role' => 'business'])->getJson('/products/all')->assertOk()->assertExactJson([]);
    }

    public function test_save_to_json_only_writes_ticket_files(): void
    {
        $this->asAdmin()->postJson('/save-to-json', [
            'to' => '/shell.php',
            'ticket' => ['x'],
        ])->assertStatus(422);

        $this->asAdmin()->postJson('/save-to-json', [
            'to' => '/json/../index.php',
            'ticket' => ['x'],
        ])->assertStatus(422);

        $this->assertFileDoesNotExist(public_path('shell.php'));
    }

    public function test_save_json_rejects_unlisted_and_admin_only_files(): void
    {
        $this->call('POST', '/save-json/login', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"email":"a","password":"b"}')
            ->assertForbidden();

        $this->call('POST', '/save-json/theme-data', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')
            ->assertForbidden();
    }

    public function test_chat_bot_webhook_rejects_unsigned_requests(): void
    {
        $this->postJson('/api/chat-bot', ['From' => 'whatsapp:+100', 'Body' => 'octocat'])->assertForbidden();
    }
}
