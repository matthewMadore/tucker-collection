<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * To the owners when a buyer disputes a charge with their bank, and again
 * when the dispute closes. Responding (evidence) happens in Stripe.
 */
final class PaymentDisputed extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  'open'|'won'|'lost'  $outcome
     */
    public function __construct(
        public Order $order,
        public string $disputeId,
        public string $outcome,
        public string $reason,
        public ?CarbonImmutable $respondBy = null,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $piece = $this->pieceName();

        return new Envelope(subject: match ($this->outcome) {
            'won' => "Dispute won: {$piece}",
            'lost' => "Dispute lost: {$piece}",
            default => "Payment disputed: {$piece}",
        });
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.payment-disputed', with: [
            'pieceName' => $this->pieceName(),
            'disputeUrl' => "https://dashboard.stripe.com/disputes/{$this->disputeId}",
        ]);
    }

    private function pieceName(): string
    {
        // Every order has its item (checkout creates them together).
        return $this->order->items()->firstOrFail()->name_snapshot;
    }
}
