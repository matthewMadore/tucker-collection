<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\ContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * To the shop's owners when someone sends the contact form. Replying to it
 * replies to the visitor.
 */
final class ContactMessageReceived extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public ContactMessage $contactMessage)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->contactMessage->email, $this->contactMessage->name)],
            subject: "New message: {$this->contactMessage->topic->label()}",
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.contact-message-received', with: [
            'pieceName' => $this->contactMessage->artPiece?->name,
            'messagesUrl' => route('messages.index'),
        ]);
    }
}
