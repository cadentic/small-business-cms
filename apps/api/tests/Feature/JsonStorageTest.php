<?php

namespace Tests\Feature;

use App\Support\JsonStore;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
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

    public function test_admin_menu_saves_and_loads_as_the_same_array(): void
    {
        $this->backup(public_path('menu.json'));
        $this->backup(public_path('json/builder/menus/main.json'));
        $menu = [['id' => 1, 'title' => 'Home', 'children' => []], ['id' => 2, 'title' => 'About']];

        $this->asAdmin()->postJson('/export_menu', ['body' => $menu])->assertOk();

        $this->assertSame($menu, $this->get('/import_menu')->json());
    }

    public function test_admin_theme_settings_save_to_public_json(): void
    {
        $path = public_path('json/theme-data.json');
        $this->backup($path);
        $data = ['theme' => 'v3', 'dark' => true];

        $this->asAdmin()->call('POST', '/save-json/theme-data', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($data))
            ->assertNoContent();

        $this->assertSame($data, json_decode(file_get_contents($path), true));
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

    public function test_enquiries_append_to_a_private_array(): void
    {
        $this->postJson('/enquiry', ['name' => 'A', 'email' => 'a@example.com', 'message' => 'Hi'])->assertOk();
        $this->postJson('/enquiry', ['name' => 'B', 'email' => 'b@example.com', 'message' => 'Hello'])->assertOk();

        $saved = JsonStore::read(JsonStore::privatePath('enquiry.json'));
        $this->assertCount(2, $saved);
        $this->assertSame('b@example.com', $saved[1]->email);
    }

    public function test_support_ticket_is_created_replied_to_and_updated(): void
    {
        Mail::fake();
        $history = JsonStore::publicPath('contact-us-history.json');
        $this->backup($history);
        $before = glob(JsonStore::publicPath('tickets/*.json'));

        $this->post('/contact-us', ['subject' => 'Printer', 'firstname' => 'A', 'lastname' => 'B', 'mail' => 'a@example.com'])
            ->assertOk();

        $tickets = JsonStore::read($history)->tickets;
        $id = end($tickets)->ticket_number;
        $ticketPath = JsonStore::publicPath("tickets/{$id}.json");
        $this->backups[$ticketPath] = null; // a new file, removed after the test

        // Admin reply, sent the way the admin panel sends it.
        $thread = json_decode(file_get_contents($ticketPath), true);
        $thread[] = ['reply' => '<p>On it</p>', 'replier' => 'admin'];
        $this->asAdmin()->postJson('/save-to-json', ['to' => "/json/tickets/{$id}.json", 'ticket' => $thread])->assertOk();

        // Customer follow-up.
        $this->post("/contact/{$id}", ['assistance' => 'Still broken'])->assertOk();

        $saved = json_decode(file_get_contents($ticketPath), true);
        $this->assertCount(3, $saved);
        $this->assertSame('client', $saved[0]['replier']);
        $this->assertSame('admin', $saved[1]['replier']);
        $this->assertSame('Still broken', $saved[2][0]['assistance']);
        $this->assertNotContains($ticketPath, $before, 'An existing ticket file was reused.');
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
