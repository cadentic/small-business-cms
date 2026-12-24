<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    public static function adminGetRoutes(): array
    {
        return [
            ['/businessregistration/validate/1'],
            ['/employeeregistration/validate/1'],
            ['/businessregistration/show/1'],
            ['/employeeregistration/show/1'],
        ];
    }

    #[DataProvider('adminGetRoutes')]
    public function test_admin_pages_need_an_admin_session(string $url): void
    {
        $this->get($url)->assertForbidden();
        $this->withSession(['role' => 'employee'])->get($url)->assertForbidden();
    }

    public static function adminPostRoutes(): array
    {
        return [
            ['/product/add'],
            ['/invoice/create'],
            ['/api/builder/media'],
            ['/api/tickets/123456789/reply'],
        ];
    }

    #[DataProvider('adminPostRoutes')]
    public function test_admin_writes_need_an_admin_session(string $url): void
    {
        $this->postJson($url, [])->assertForbidden();
    }

    public static function adminApiRoutes(): array
    {
        return [
            ['/api/builder/dashboard'],
            ['/api/builder/registrations'],
            ['/api/builder/enquiries'],
            ['/api/builder/transactions'],
            ['/api/builder/media'],
            ['/api/builder/users'],
            ['/api/builder/roles'],
        ];
    }

    #[DataProvider('adminApiRoutes')]
    public function test_admin_api_needs_an_admin_session(string $url): void
    {
        $this->getJson($url)->assertForbidden();
        $this->withSession(['role' => 'employee'])->getJson($url)->assertForbidden();
        $this->asAdmin()->getJson($url)->assertOk();
    }

    public function test_invoices_and_products_need_the_right_role(): void
    {
        $this->getJson('/invoices/all')->assertForbidden();
        $this->getJson('/products/all')->assertForbidden();
        $this->postJson('/invoice/create', ['data' => ['a' => 1]])->assertForbidden();

        $this->asCustomer()->getJson('/invoices/all')->assertOk()->assertExactJson([]);
        $this->asCustomer()->getJson('/products/all')->assertForbidden();
        $this->asStaff('finance')->getJson('/products/all')->assertOk();
    }

    public function test_the_old_ticket_file_writer_is_gone(): void
    {
        $this->asAdmin()->postJson('/save-to-json', ['to' => '/json/tickets/1.json', 'ticket' => ['x']])->assertNotFound();
        $this->assertFileDoesNotExist(public_path('json/tickets/1.json'));
    }

    public function test_chat_bot_webhook_rejects_unsigned_requests(): void
    {
        $this->postJson('/api/chat-bot', ['From' => 'whatsapp:+100', 'Body' => 'octocat'])->assertForbidden();
    }
}
