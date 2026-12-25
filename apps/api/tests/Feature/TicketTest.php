<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Support\Tickets;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TicketTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function open(array $extra = []): array
    {
        return $this->withVerifiedEmail('asha@example.com')->postJson('/contact-us', ['subject' => 'Printer jams', 'firstname' => 'Asha', 'mail' => 'asha@example.com', 'details' => 'It jams on page 2'] + $extra)
            ->assertCreated()->json();
    }

    public function test_tickets_are_private_files_with_random_numbers(): void
    {
        $a = $this->open();
        $b = $this->open();

        $this->assertMatchesRegularExpression('/^\d{9}$/', $a['number']);
        $this->assertNotSame((int) $a['number'] + 1, (int) $b['number']);
        $this->assertFileExists(Tickets::path($a['number']));
        $this->assertFileDoesNotExist(public_path("json/tickets/{$a['number']}.json"));
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('asha@example.com') && str_contains($m->actionUrl, "token={$a['token']}"));
    }

    public function test_a_guest_needs_the_secret_link_to_read_or_reply(): void
    {
        $t = $this->open();

        $this->getJson("/api/tickets/{$t['number']}")->assertNotFound();
        $this->getJson("/api/tickets/{$t['number']}?token=wrong")->assertNotFound();
        $this->getJson("/api/tickets/{$t['number']}?token={$t['token']}")
            ->assertOk()
            ->assertJsonPath('subject', 'Printer jams')
            ->assertJsonPath('messages.0.body', 'It jams on page 2')
            ->assertJsonMissingPath('token_hash')
            ->assertJsonMissingPath('token_enc');

        $this->postJson("/contact/{$t['number']}", ['message' => 'Anyone?'])->assertNotFound();
        $this->postJson("/contact/{$t['number']}?token={$t['token']}", ['message' => 'Anyone?'])->assertOk()->assertJsonPath('status', 'customer replied');
    }

    public function test_customers_see_only_their_own_tickets(): void
    {
        $mine = $this->asCustomer('business', 1, 'one@example.com')->postJson('/contact-us', ['subject' => 'Mine'])->assertCreated()->json('number');
        $this->flushSession();
        $theirs = $this->asCustomer('business', 2, 'two@example.com')->postJson('/contact-us', ['subject' => 'Theirs'])->assertCreated()->json('number');
        $this->flushSession();

        $this->asCustomer('business', 1, 'one@example.com')->getJson('/api/tickets')->assertJsonCount(1)->assertJsonPath('0.subject', 'Mine');
        $this->asCustomer('business', 1, 'one@example.com')->getJson("/api/tickets/{$mine}")->assertOk();
        $this->asCustomer('business', 1, 'one@example.com')->getJson("/api/tickets/{$theirs}")->assertNotFound();
        $this->flushSession();
        $this->getJson('/api/tickets')->assertForbidden();
    }

    public function test_staff_replies_are_appended_on_the_server(): void
    {
        $t = $this->open();

        $this->asStaff('support')->getJson('/api/tickets')->assertJsonCount(1);
        $this->asStaff('support')->postJson("/api/tickets/{$t['number']}/reply", ['message' => 'Try a new cartridge'])
            ->assertOk()
            ->assertJsonPath('status', 'answered')
            ->assertJsonCount(2, 'messages')
            ->assertJsonPath('messages.1.from', 'staff')
            ->assertJsonPath('messages.0.body', 'It jams on page 2');

        $this->asStaff('support')->putJson("/api/tickets/{$t['number']}/status", ['status' => 'closed'])->assertOk()->assertJsonPath('status', 'closed');
        $this->asStaff('editor')->postJson("/api/tickets/{$t['number']}/reply", ['message' => 'x'])->assertForbidden();

        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('asha@example.com') && str_contains($m->title, 'New answer'));
    }

    public function test_old_public_tickets_move_to_the_private_store(): void
    {
        $public = $this->privateRoot.'/public';
        File::ensureDirectoryExists($public.'/json/tickets');
        $this->app->usePublicPath($public);
        file_put_contents($public.'/json/contact-us-history.json', json_encode(['title' => 'My tickets', 'tickets' => [['ticket_number' => 1726456701, 'subject' => 'Old', 'status' => 'Closed', 'created_date' => '08/07/2020', 'closed_date' => '09/07/2020']]]));
        file_put_contents($public.'/json/tickets/1726456701.json', json_encode([
            ['name' => 'S', 'email' => 's@example.com', 'subject' => 'Old', 'details' => 'Help', 'replier' => 'client'],
            ['reply' => '<p>Done</p>', 'replier' => 'admin'],
        ]));

        $this->artisan('app:move-private-data')->assertSuccessful();

        $ticket = Tickets::find('1726456701');
        $this->assertSame('closed', $ticket['status']);
        $this->assertSame(['customer', 'staff'], array_column($ticket['messages'], 'from'));
        $this->assertSame('Done', $ticket['messages'][1]['body']);
        $this->assertFileDoesNotExist($public.'/json/tickets/1726456701.json');
        $this->assertArrayNotHasKey('tickets', json_decode(file_get_contents($public.'/json/contact-us-history.json'), true));
    }
}
