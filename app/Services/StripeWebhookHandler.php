<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Enums\ArtPieceStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Mail\OrderConfirmed;
use App\Mail\OrderReceived;
use App\Mail\OrderUpdated;
use App\Mail\PaymentDisputed;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Stripe\Charge;
use Stripe\Dispute;
use Stripe\PaymentIntent;
use Stripe\StripeObject;

/**
 * Applies verified Stripe events. The webhook, not the buyer's browser, is
 * the source of truth for payment: it's signed, retried, and arrives even
 * if the buyer closes the tab.
 */
final class StripeWebhookHandler
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly OrderService $orders,
    ) {}

    /**
     * Recording the event and applying it happen in one transaction: if
     * applying fails, the event isn't recorded either, so Stripe's retry
     * runs it again. (An earlier version recorded first, so a failed attempt
     * made every retry a silent no-op.)
     *
     * The object is the event's data.object, which Stripe's SDK has already
     * turned into its typed class (a PaymentIntent, Charge or Dispute).
     * An event whose object isn't the expected class is recorded and
     * otherwise ignored.
     */
    public function handle(string $eventId, string $type, StripeObject $object): void
    {
        DB::transaction(function () use ($eventId, $type, $object): void {
            $isFirstDelivery = DB::table('stripe_events_processed')->insertOrIgnore([
                'stripe_event_id' => $eventId,
                'type' => $type,
            ]) === 1;

            if (! $isFirstDelivery) {
                return;
            }

            match (true) {
                $type === 'payment_intent.succeeded' && $object instanceof PaymentIntent => $this->paymentSucceeded($eventId, $object),
                $type === 'charge.refunded' && $object instanceof Charge => $this->chargeRefunded($eventId, $object),
                $type === 'charge.dispute.created' && $object instanceof Dispute => $this->disputeCreated($eventId, $object),
                $type === 'charge.dispute.closed' && $object instanceof Dispute => $this->disputeClosed($eventId, $object),
                default => null,
            };
        });
    }

    private function paymentSucceeded(string $eventId, PaymentIntent $intent): void
    {
        $payment = $this->findPayment($eventId, $intent->id);

        if ($payment === null) {
            return;
        }

        /*
         * Already paid through an earlier event (Stripe can send the same
         * outcome under a new event id): never move it backwards.
         */
        if ($payment->status === PaymentStatus::Succeeded) {
            return;
        }

        // Lock the order so the hold-expiry job can't cancel it mid-update.
        $order = Order::with('items.artPiece')->lockForUpdate()->findOrFail($payment->order_id);

        /*
         * The hold expired and the order was cancelled before the payment
         * landed. Expiry cancels the payment at Stripe first, so this should
         * be rare, but if it happens the buyer was charged for a piece that's
         * back on sale: refund them instead of selling it. If the refund
         * fails, the webhook fails and Stripe's retry tries again.
         */
        if ($order->status !== OrderStatus::Pending) {
            $this->gateway->refund($payment->stripe_payment_intent_id);

            Log::warning('Stripe payment succeeded for an order that is no longer pending; refunded it.', [
                'event' => $eventId,
                'payment_id' => $payment->id,
                'order_id' => $order->id,
                'order_status' => $order->status->value,
            ]);

            return;
        }

        /*
         * The charge must match what we asked for, or the order is flagged
         * for review instead of paid.
         */
        $amountMatches = $intent->amount === $payment->amount_cents;
        $currencyMatches = strtoupper($intent->currency) === $payment->currency;

        if (! $amountMatches || ! $currencyMatches) {
            Log::error('Stripe payment does not match the order; not marking it paid.', [
                'event' => $eventId,
                'payment_id' => $payment->id,
                'order_id' => $payment->order_id,
                'expected' => [$payment->amount_cents, $payment->currency],
                'received' => [$intent->amount, $intent->currency],
            ]);

            return;
        }

        if ($payment->status === PaymentStatus::Pending) {
            $payment->transitionTo(PaymentStatus::Processing, ['stripe_event_id' => $eventId]);
        }
        $payment->transitionTo(PaymentStatus::Succeeded, ['stripe_event_id' => $eventId]);

        $order->transitionTo(OrderStatus::Paid, ['placed_at' => now()]);

        foreach ($order->items as $item) {
            $item->piece()->transitionTo(ArtPieceStatus::Sold, ['held_until' => null]);
        }

        // Both are queued to send after this transaction commits.
        Mail::to($order->buyer_email)->queue(new OrderConfirmed($order));
        Mail::to(User::all())->queue(new OrderReceived($order));
    }

    /**
     * A refund made outside the app (in Stripe's dashboard). The app's own
     * refunds also produce this event; their order is already refunded, so
     * it's skipped, as is the late-payment refund of a cancelled order.
     */
    private function chargeRefunded(string $eventId, Charge $charge): void
    {
        if (! $charge->refunded) {
            Log::warning('Partial refund made in Stripe; the app only records full refunds.', [
                'event' => $eventId,
                'intent' => self::intentId($charge->payment_intent),
                'amount_refunded' => $charge->amount_refunded,
            ]);

            return;
        }

        $order = $this->lockOrderForIntent($eventId, $charge->payment_intent);

        if ($order === null || ! $order->status->canTransitionTo(OrderStatus::Refunded)) {
            return;
        }

        $this->orders->recordRefund($order);
        Mail::to($order->buyer_email)->queue(new OrderUpdated($order));
    }

    /**
     * The buyer asked their bank to reverse the charge. Stripe has already
     * taken the money back while the dispute is open.
     */
    private function disputeCreated(string $eventId, Dispute $dispute): void
    {
        $order = $this->lockOrderForIntent($eventId, $dispute->payment_intent);

        if ($order === null) {
            return;
        }

        if ($order->payment?->status->canTransitionTo(PaymentStatus::Disputed) !== true) {
            Log::warning('Stripe dispute for a payment that is not succeeded.', ['event' => $eventId, 'order_id' => $order->id]);

            return;
        }

        $order->payment->transitionTo(PaymentStatus::Disputed);

        $dueBy = $dispute->evidence_details->due_by;
        $this->emailOwners($order, $dispute, 'open', $dueBy === null ? null : CarbonImmutable::createFromTimestamp($dueBy));
    }

    /**
     * Lost: the money stays with the buyer, so the order is recorded as
     * refunded. Won (or an inquiry closed without a chargeback): the
     * payment is ours again.
     */
    private function disputeClosed(string $eventId, Dispute $dispute): void
    {
        $order = $this->lockOrderForIntent($eventId, $dispute->payment_intent);

        if ($order === null || $order->payment?->status !== PaymentStatus::Disputed) {
            return;
        }

        $lost = $dispute->status === 'lost';

        if ($lost) {
            $this->orders->recordRefund($order);
        } else {
            $order->payment->transitionTo(PaymentStatus::Succeeded);
        }

        $this->emailOwners($order, $dispute, outcome: $lost ? 'lost' : 'won');
    }

    /**
     * @param  'open'|'won'|'lost'  $outcome
     */
    private function emailOwners(Order $order, Dispute $dispute, string $outcome, ?CarbonImmutable $respondBy = null): void
    {
        Mail::to(User::all())->queue(new PaymentDisputed($order, $dispute->id, $outcome, $dispute->reason, $respondBy));
    }

    /**
     * A charge or dispute names its PaymentIntent by id, or (when expanded)
     * as the object itself, or not at all (a charge made without one, so
     * not one of this shop's). Null is handled here, once: everything
     * after takes a real id.
     */
    private static function intentId(PaymentIntent|string|null $intent): ?string
    {
        return $intent instanceof PaymentIntent ? $intent->id : $intent;
    }

    private function findPayment(string $eventId, string $intentId): ?Payment
    {
        $payment = Payment::query()->where('stripe_payment_intent_id', $intentId)->first();

        if ($payment === null) {
            Log::warning('Stripe webhook for an unknown payment intent.', ['event' => $eventId, 'intent' => $intentId]);
        }

        return $payment;
    }

    /**
     * The locked order a charge or dispute's payment belongs to, or null if
     * it has no payment intent or none of ours.
     */
    private function lockOrderForIntent(string $eventId, PaymentIntent|string|null $intent): ?Order
    {
        $intentId = self::intentId($intent);

        return $intentId === null ? null : $this->lockOrderFor($eventId, $intentId);
    }

    /**
     * Locked like staff actions lock it, so a dashboard refund or dispute
     * can't interleave with a refund or shipment from the Sales page.
     */
    private function lockOrderFor(string $eventId, string $intentId): ?Order
    {
        $payment = $this->findPayment($eventId, $intentId);

        return $payment === null
            ? null
            : Order::with(['payment', 'items.artPiece', 'shipment'])->lockForUpdate()->findOrFail($payment->order_id);
    }
}
