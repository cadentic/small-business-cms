<?php

namespace App\Mail;

use App\Support\JsonStore;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class attachmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public $demo) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Aggrement');
    }

    public function content(): Content
    {
        return new Content(view: 'mails.agreement');
    }

    public function attachments(): array
    {
        return [
            Attachment::fromPath(JsonStore::privatePath('businessregistration/'.$this->demo.'.pdf'))
                ->as('agreement.pdf'),
        ];
    }
}
