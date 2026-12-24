<?php

namespace Tests\Feature;

use App\Billing\Billing;
use App\Support\JsonStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    public function test_dashboard_counts_come_from_the_json_files(): void
    {
        JsonStore::write(JsonStore::privatePath('employeeregistration/user.json'), [
            ['id' => 1, 'name' => 'E', 'email' => 'e@example.com', 'password' => 'hash', 'signature' => 'x', 'validated' => false],
            ['id' => 2, 'name' => 'F', 'email' => 'f@example.com', 'password' => 'hash', 'validated' => true],
        ]);
        foreach ([['a1', 'issued', 100], ['a2', 'paid', 25], ['a3', 'draft', 999], ['a4', 'void', 50]] as [$id, $status, $total]) {
            JsonStore::write(Billing::path($id), ['id' => $id, 'status' => $status, 'totals' => ['total' => $total]]);
        }
        JsonStore::write(JsonStore::privatePath('enquiry.json'), [['name' => 'N', 'email' => 'n@example.com', 'message' => 'Hi', 'date' => '2026-12-24 10:00:00']]);
        JsonStore::write(JsonStore::privatePath('products.json'), [['id' => 'p1', 'name' => 'Chair', 'unit_price' => 100, 'gst_rate' => 18]]);

        $this->useShippedContent();
        $response = $this->asAdmin()->getJson('/api/builder/dashboard')->assertOk();

        $response->assertJsonPath('counts.registrations', 2)
            ->assertJsonPath('counts.waiting', 1)
            ->assertJsonPath('counts.invoices', 2)
            ->assertJsonPath('invoice_total', 125)
            ->assertJsonPath('counts.enquiries', 1)
            ->assertJsonPath('counts.products', 1)
            ->assertJsonPath('recent.waiting.0.email', 'e@example.com')
            ->assertJsonMissingPath('recent.waiting.0.password')
            ->assertJsonMissingPath('recent.waiting.0.signature');

        $this->assertGreaterThan(0, $response->json('counts.pages'));
    }

    public function test_enquiries_and_transactions_are_listed_for_admins(): void
    {
        JsonStore::write(JsonStore::privatePath('enquiry.json'), [
            ['name' => 'Old', 'date' => '2026-01-01 10:00:00'],
            ['name' => 'New', 'date' => '2026-12-01 10:00:00'],
        ]);
        JsonStore::write(JsonStore::privatePath('transaction_history.json'), [['type' => 'Milestone payment', 'amount' => 400]]);

        $this->asAdmin()->getJson('/api/builder/enquiries')->assertJsonPath('0.name', 'New');
        $this->asAdmin()->getJson('/api/builder/transactions')->assertJsonPath('0.amount', 400);
    }

    public function test_images_upload_into_public_uploads(): void
    {
        $public = $this->privateRoot.'/public';
        File::ensureDirectoryExists($public);
        $this->app->usePublicPath($public);

        $this->asAdmin()->post('/api/builder/media', ['file' => UploadedFile::fake()->image('Team Photo.png')], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('url', fn ($url) => (bool) preg_match('#^/uploads/team_photo-[0-9a-f]{8}\.png$#', $url));

        $name = basename($this->asAdmin()->getJson('/api/builder/media')->json('0.url'));
        $this->assertFileExists($public.'/uploads/'.$name);

        // A different file with the same name gets its own name, so pages using the first keep it.
        $this->asAdmin()->post('/api/builder/media', ['file' => UploadedFile::fake()->image('Team Photo.png', 20, 20)], ['Accept' => 'application/json'])->assertCreated();
        $this->assertCount(2, File::files($public.'/uploads'));
    }

    public function test_scripts_and_svg_cannot_be_uploaded(): void
    {
        $public = $this->privateRoot.'/public';
        File::ensureDirectoryExists($public);
        $this->app->usePublicPath($public);

        foreach (['shell.php', 'logo.svg', 'page.html'] as $name) {
            $this->asAdmin()->post('/api/builder/media', ['file' => UploadedFile::fake()->create($name, 1, 'image/png')], ['Accept' => 'application/json'])
                ->assertStatus(422);
        }

        $this->assertDirectoryDoesNotExist($public.'/uploads');
    }
}
