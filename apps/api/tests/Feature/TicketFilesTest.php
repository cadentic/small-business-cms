<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TicketFilesTest extends TestCase
{
    private function open(array $files): array
    {
        return $this->withVerifiedEmail('asha@example.com', 'a@example.com')->post('/contact-us', ['subject' => 'Printer', 'mail' => 'asha@example.com', 'details' => 'It jams', 'files' => $files], ['Accept' => 'application/json'])
            ->assertCreated()->json();
    }

    public function test_files_sent_with_a_ticket_are_kept_privately_and_downloaded_by_its_reader(): void
    {
        Mail::fake();
        ['number' => $number, 'token' => $token] = $this->open([UploadedFile::fake()->create('error log.pdf', 20, 'application/pdf')]);

        $file = $this->getJson("/api/tickets/{$number}?token={$token}")->assertOk()->json('messages.0.files.0');
        $this->assertSame('error log.pdf', $file['name']);
        $this->assertSame("/api/tickets/{$number}/files/{$file['id']}", $file['url']);

        $download = $this->get("{$file['url']}?token={$token}")->assertOk();
        $this->assertStringContainsString('attachment', $download->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));

        // Without the token (or with another one) the file is not there.
        $this->get($file['url'])->assertNotFound();
        $this->get("{$file['url']}?token=wrong")->assertNotFound();
        $this->assertFileDoesNotExist(public_path("json/tickets/{$number}.json"));
    }

    public function test_only_safe_kinds_of_file_up_to_five_are_accepted(): void
    {
        $this->withVerifiedEmail('asha@example.com', 'a@example.com')->post('/contact-us', ['subject' => 'x', 'mail' => 'a@example.com', 'files' => [UploadedFile::fake()->create('page.html', 1, 'text/html')]], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('files.0');
        $this->withVerifiedEmail('asha@example.com', 'a@example.com')->post('/contact-us', ['subject' => 'x', 'mail' => 'a@example.com', 'files' => [UploadedFile::fake()->create('run.php', 1)]], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->withVerifiedEmail('asha@example.com', 'a@example.com')->post('/contact-us', ['subject' => 'x', 'mail' => 'a@example.com', 'files' => array_fill(0, 6, UploadedFile::fake()->image('a.png'))], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('files');
        $this->withVerifiedEmail('asha@example.com', 'a@example.com')->post('/contact-us', ['subject' => 'x', 'mail' => 'a@example.com', 'files' => [UploadedFile::fake()->create('big.pdf', 11000, 'application/pdf')]], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_customers_and_support_can_attach_files_to_replies(): void
    {
        Mail::fake();
        ['number' => $number, 'token' => $token] = $this->open([]);

        $this->post("/contact/{$number}?token={$token}", ['files' => [UploadedFile::fake()->image('screen.png')]], ['Accept' => 'application/json'])->assertOk();
        $this->asStaff('support')->post("/api/tickets/{$number}/reply", ['message' => 'Try this driver', 'files' => [UploadedFile::fake()->create('driver.zip', 5, 'application/zip')]], ['Accept' => 'application/json'])->assertOk();

        $messages = $this->getJson("/api/tickets/{$number}")->assertOk()->json('messages');
        $this->assertSame('screen.png', $messages[1]['files'][0]['name']);
        $this->assertSame('driver.zip', $messages[2]['files'][0]['name']);
        $this->get($messages[2]['files'][0]['url'])->assertOk();

        // Someone else's ticket file stays hidden from a signed-in customer.
        $this->flushSession();
        $this->asCustomer('business', 9, 'other@example.com')->get($messages[2]['files'][0]['url'])->assertNotFound();
    }
}
