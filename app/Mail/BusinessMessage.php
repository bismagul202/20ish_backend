<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class BusinessMessage extends Mailable
{
    public function __construct(private readonly string $sender, private readonly array $message) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->sender, $this->message['from_name']),
            replyTo: [new Address($this->message['reply_to'])],
            subject: $this->message['subject'],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.business', text: 'mail.business-text', with: ['messageData' => $this->message]);
    }
}
