<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Str;

/** A plain notice: a subject, a few lines of text and an optional button. All text is escaped. */
class Notice extends Mailable
{
    use Queueable;

    /** @param string[] $lines */
    public function __construct(
        public string $title,
        public array $lines,
        public ?string $actionText = null,
        public ?string $actionUrl = null,
        public ?string $attachPath = null,
        public ?string $attachName = null,
        public ?string $replyToAddress = null,
        public ?string $threadId = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title, replyTo: $this->replyToAddress ? [new Address($this->replyToAddress)] : []);
    }

    /** Ticket emails carry an id the support mailbox recognises when the customer answers. */
    public function headers(): Headers
    {
        if (! $this->threadId) {
            return new Headers;
        }

        $domain = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';

        return new Headers(messageId: "{$this->threadId}.".Str::lower(Str::random(10))."@{$domain}");
    }

    public function content(): Content
    {
        return new Content(view: 'mails.notice');
    }

    public function attachments(): array
    {
        return $this->attachPath ? [Attachment::fromPath($this->attachPath)->as($this->attachName ?? basename($this->attachPath))] : [];
    }
}
