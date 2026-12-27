<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * To the shop's owners when the site hits an unexpected error. Sent at
 * once with sendNow() (see ErrorAlerts): the queue may be what's broken.
 */
final class ErrorAlert extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $errorType,
        public string $errorMessage,
        public string $where,
        public string $logFile,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Site error: {$this->errorType}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.error-alert');
    }
}
