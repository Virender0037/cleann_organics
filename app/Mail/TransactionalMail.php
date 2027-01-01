<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Every email of the shop in the one branded layout. $body is plain text and $details an OrderEmailDetails table; the view escapes both. */
class TransactionalMail extends Mailable
{
    public function __construct(
        public string $title,
        public string $body,
        public ?string $actionLabel = null,
        public ?string $actionUrl = null,
        public ?string $footnote = null,
        public ?array $details = null,
    ) {
        // Only a normal web address may become a button.
        if ($actionUrl !== null && ! preg_match('#^https?://#i', $actionUrl)) {
            $this->actionUrl = null;
        }
    }

    /** An example with made-up order data. It must never look like a real customer's order, even when forwarded. */
    public function markAsTest(): static
    {
        $this->title = '[TEST] '.$this->title;
        $this->body = "[TEST] This is an example from the admin panel. Names, orders and amounts are made up. Nothing was ordered, paid or shipped.\n\n".$this->body;
        $this->footnote = '[TEST] Example message. No action is needed.';

        return $this;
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
