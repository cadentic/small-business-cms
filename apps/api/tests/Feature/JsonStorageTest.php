<?php

namespace Tests\Feature;

use App\Support\JsonStore;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The CMS keeps everything in JSON files that are read and written as whole
 * arrays. These tests check that each kind of file still round-trips.
 */
class JsonStorageTest extends TestCase
{
    /** @var array<string, string|null> public files to put back after each test */
    private array $backups = [];

    private function backup(string $path): void
    {
        $this->backups[$path] = is_file($path) ? file_get_contents($path) : null;
    }

    protected function tearDown(): void
    {
        foreach ($this->backups as $path => $content) {
            $content === null ? File::delete($path) : file_put_contents($path, $content);
        }

        parent::tearDown();
    }

    public function test_products_and_invoices_append_to_their_arrays(): void
    {
        $this->asAdmin()->postJson('/product/add', ['name' => 'Chair'])->assertOk();
        $this->asAdmin()->postJson('/product/add', ['name' => 'Desk'])->assertOk();
        $this->asAdmin()->getJson('/products/all')->assertExactJson(['Chair', 'Desk']);

        $invoice = ['invoice_detail' => ['invoice_no' => '10110', 'description' => 'First invoice']];
        $this->asAdmin()->postJson('/invoice/create', ['data' => $invoice])->assertOk();
        $this->asAdmin()->getJson('/invoices/all')->assertExactJson([$invoice]);

        $this->assertFileExists(JsonStore::privatePath('invoice.json'));
        $this->assertFileDoesNotExist(public_path('json/invoice.json'));
    }

    public function test_registration_approval_flow_uses_the_private_arrays(): void
    {
        JsonStore::write(JsonStore::privatePath('employeeregistration/user.json'), [
            ['id' => 1, 'name' => 'E', 'email' => 'e@example.com', 'password' => 'x', 'validated' => false],
        ]);
        JsonStore::write(JsonStore::privatePath('employeeregistration/project.json'), [
            ['id' => 1, 'name' => 'Website', 'description' => 'Build it'],
        ]);

        $this->asAdmin()->getJson('/employeeregistration/show/1')
            ->assertOk()
            ->assertJson(['email' => 'e@example.com', 'description' => 'Build it'])
            ->assertJsonMissingPath('password');

        $this->asAdmin()->get('/employeeregistration/validate/1')->assertOk();

        $users = JsonStore::read(JsonStore::privatePath('employeeregistration/user.json'));
        $this->assertTrue($users[0]->validated);
    }
}
