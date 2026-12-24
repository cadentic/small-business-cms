<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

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
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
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
