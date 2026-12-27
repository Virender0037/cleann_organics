<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Every email of the shop in the one branded layout. $body is plain text; the view escapes it. */
class TransactionalMail extends Mailable
{
    public function __construct(
        public string $title,
        public string $body,
        public ?string $actionLabel = null,
        public ?string $actionUrl = null,
        public ?string $footnote = null,
    ) {
        // Only a normal web address may become a button.
        if ($actionUrl !== null && ! preg_match('#^https?://#i', $actionUrl)) {
            $this->actionUrl = null;
        }
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.transactional', text: 'emails.transactional-text');
    }
}
