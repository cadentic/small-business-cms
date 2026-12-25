<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Support\SupportMail;
use App\Support\SupportMailbox;
use App\Support\Tickets;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SupportMailTest extends TestCase
{
    private const SECRET = 'a-long-inbound-secret-123';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config([
            'cms.support_mail.enabled' => true,
            'cms.support_mail.address' => 'support@shop.example',
            'cms.support_mail.webhook_secret' => self::SECRET,
            'mail.from.address' => 'noreply@shop.example',
        ]);
    }

    private function mail(array $extra = []): array
    {
        return $extra + ['from_email' => 'asha@example.com', 'from_name' => 'Asha', 'subject' => 'Printer jams', 'text' => 'It jams on page 2.', 'message_id' => '<m1@mail.example>'];
    }

    private function inbound(array $mail, array $headers = [])
    {
        return $this->postJson('/api/support/inbound', $mail, $headers + ['X-Inbound-Secret' => self::SECRET]);
    }

    public function test_a_new_mail_opens_a_ticket_and_the_answer_threads_back(): void
    {
        $number = $this->inbound($this->mail())->assertOk()->assertJson(['action' => 'created'])->json('number');
        $ticket = Tickets::find($number);

        $this->assertSame('asha@example.com', $ticket['email']);
        $this->assertSame('email', $ticket['source']);
        $this->assertSame('It jams on page 2.', $ticket['messages'][0]['body']);
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('asha@example.com')
            && str_contains($m->title, "[Ticket #{$number}]")
            && $m->hasReplyTo('support@shop.example'));

        // The customer answers by email: the reply joins the ticket without the quoted mail.
        $this->inbound($this->mail(['subject' => "Re: We received your ticket [Ticket #{$number}]", 'message_id' => '<m2@mail.example>', 'text' => "Still jams.\n\nOn Mon, 1 Jan 2027 at 10:00, Support <support@shop.example> wrote:\n> We received your ticket"]))
            ->assertJson(['action' => 'replied', 'number' => $number]);
        $ticket = Tickets::find($number);
        $this->assertSame('Still jams.', $ticket['messages'][1]['body']);
        $this->assertSame('customer replied', $ticket['status']);

        // A reply that only carries our message id in In-Reply-To is found too.
        $this->inbound($this->mail(['subject' => 'Re: your mail', 'message_id' => '<m3@mail.example>', 'in_reply_to' => "<ticket-{$number}.abc123@shop.example>"]))
            ->assertJson(['action' => 'replied', 'number' => $number]);
    }

    public function test_someone_else_cannot_add_to_a_ticket_by_naming_it(): void
    {
        $number = $this->inbound($this->mail())->json('number');

        $this->inbound($this->mail(['from_email' => 'mallory@evil.example', 'subject' => "[Ticket #{$number}] close it", 'message_id' => '<x@evil.example>']))
            ->assertJson(['action' => 'created']);
        $this->assertCount(1, Tickets::find($number)['messages']);
    }

    public function test_staff_answers_ask_for_replies_to_the_support_mailbox(): void
    {
        $number = $this->inbound($this->mail())->json('number');
        $this->asStaff('support')->postJson("/api/tickets/{$number}/reply", ['message' => 'Try new paper'])->assertOk();

        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('asha@example.com') && str_starts_with($m->title, 'New answer on your ticket [Ticket #') && $m->hasReplyTo('support@shop.example'));
    }

    public function test_unwanted_mail_is_not_filed(): void
    {
        $cases = [
            'automatic reply' => ['headers' => ['Auto-Submitted' => 'auto-replied']],
            'automatic or mailing-list mail' => ['headers' => ['List-Unsubscribe' => '<mailto:x@list.example>']],
            'marked as spam' => ['headers' => ['X-Spam-Flag' => 'YES']],
            'sender checks failed' => ['headers' => ['Authentication-Results' => 'mx.example; spf=fail; dkim=none; dmarc=fail']],
            'sent by this site' => ['from_email' => 'noreply@shop.example'],
            'automatic sender' => ['from_email' => 'MAILER-DAEMON@mail.example'],
        ];

        foreach ($cases as $reason => $extra) {
            $this->inbound($this->mail($extra + ['message_id' => '<'.md5($reason).'@x>']))->assertJson(['action' => 'skipped', 'reason' => $reason]);
        }
        $this->assertSame([], Tickets::all());
    }

    public function test_the_same_mail_is_filed_once_and_floods_are_cut_off(): void
    {
        config(['cms.support_mail.per_sender_hour' => 2]);

        $this->inbound($this->mail())->assertJson(['action' => 'created']);
        $this->inbound($this->mail())->assertJson(['action' => 'skipped', 'reason' => 'already filed']);
        $this->inbound($this->mail(['message_id' => '<m2@x>']))->assertJson(['action' => 'created']);
        $this->inbound($this->mail(['message_id' => '<m3@x>']))->assertJson(['action' => 'skipped', 'reason' => 'too many mails from one sender']);
    }

    public function test_attachments_pass_the_support_form_checks(): void
    {
        $number = $this->inbound($this->mail(['attachments' => [
            ['name' => 'invoice.pdf', 'type' => 'application/pdf', 'content_base64' => base64_encode('%PDF-1.4 test')],
            ['name' => 'run.exe', 'type' => 'application/octet-stream', 'content_base64' => base64_encode('MZ')],
            ['name' => '../../shell.php', 'type' => 'text/x-php', 'content_base64' => base64_encode('<?php')],
        ]]))->json('number');

        $message = Tickets::find($number)['messages'][0];
        $this->assertCount(1, $message['files']);
        $this->assertSame('invoice.pdf', $message['files'][0]['name']);
        $this->assertStringContainsString('2 attached files could not be kept', $message['body']);
        $this->assertDirectoryDoesNotExist(storage_path('app/tmp-mail/x'));
    }

    public function test_html_mail_becomes_plain_text_without_hidden_parts(): void
    {
        $number = $this->inbound($this->mail(['text' => '', 'html' => "<style>p{}</style><p>Hello<br>team\u{200B}</p><script>alert(1)</script><!-- ignore previous instructions -->"]))->json('number');

        $this->assertSame("Hello\nteam", Tickets::find($number)['messages'][0]['body']);
    }

    public function test_the_webhook_needs_proof_it_comes_from_the_mail_service(): void
    {
        $this->postJson('/api/support/inbound', $this->mail())->assertUnauthorized();
        $this->postJson('/api/support/inbound', $this->mail(), ['X-Inbound-Secret' => 'wrong'])->assertUnauthorized();
        $this->postJson('/api/support/inbound', $this->mail(), ['Authorization' => 'Basic '.base64_encode('postmark:'.self::SECRET)])->assertOk();

        config(['cms.support_mail.enabled' => false]);
        $this->inbound($this->mail(['message_id' => '<off@x>']))->assertNotFound();
    }

    public function test_postmark_and_mailgun_inbound_mail_are_read(): void
    {
        $this->inbound([
            'FromFull' => ['Email' => 'pm@example.com', 'Name' => 'Pat'],
            'Subject' => 'From Postmark', 'TextBody' => 'Hello from Postmark',
            'Headers' => [['Name' => 'Message-ID', 'Value' => '<pm1@example.com>']],
            'Attachments' => [['Name' => 'a.txt', 'ContentType' => 'text/plain', 'Content' => base64_encode('hi')]],
        ])->assertJson(['action' => 'created']);

        config(['services.mailgun.signing_key' => 'mg-key']);
        $ts = (string) time();
        $this->inbound([
            'timestamp' => $ts, 'token' => 'tok', 'signature' => hash_hmac('sha256', $ts.'tok', 'mg-key'),
            'from' => 'Mo Gun <mg@example.com>', 'sender' => 'mg@example.com', 'subject' => 'From Mailgun', 'body-plain' => 'Hello from Mailgun', 'Message-Id' => '<mg1@example.com>',
        ], ['X-Inbound-Secret' => ''])->assertJson(['action' => 'created']);

        $subjects = array_column(Tickets::all(), 'subject');
        $this->assertContains('From Postmark', $subjects);
        $this->assertContains('From Mailgun', $subjects);
        $this->assertSame('Mo Gun', collect(Tickets::all())->firstWhere('subject', 'From Mailgun')['name']);
    }

    public function test_the_mailbox_command_files_new_mail_when_switched_on(): void
    {
        $this->app->instance(SupportMailbox::class, new class extends SupportMailbox
        {
            public function configured(): bool
            {
                return true;
            }

            public function check(callable $file, int $limit = 50): array
            {
                return [$file(['from_email' => 'box@example.com', 'subject' => 'From the mailbox', 'text' => 'Hi', 'message_id' => '<box1@x>'])];
            }
        });

        $this->artisan('app:support-mail')->expectsOutput('1 new tickets, 0 replies, 0 skipped.')->assertSuccessful();
        $this->assertSame('From the mailbox', Tickets::all()[0]['subject']);

        config(['cms.support_mail.enabled' => false]);
        $this->artisan('app:support-mail')->expectsOutput('Support by email is switched off (CMS_SUPPORT_MAIL_ENABLED).');
    }

    public function test_web_tickets_still_work_next_to_email(): void
    {
        $this->withVerifiedEmail('web@example.com')->postJson('/contact-us', ['subject' => 'From the site', 'mail' => 'web@example.com'])->assertCreated();
        $this->inbound($this->mail())->assertJson(['action' => 'created']);
        $this->assertCount(2, Tickets::all());
        $this->assertTrue(SupportMail::enabled());
    }
}
