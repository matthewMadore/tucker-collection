<?php

declare(strict_types=1);

namespace App\Gateways;

use App\Contracts\PaymentGateway;
use App\Models\Order;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;

/**
 * The only class that calls the Stripe API. Used whenever STRIPE_SECRET is
 * set (see AppServiceProvider); otherwise the fake gateway is used.
 */
final class StripePaymentGateway implements PaymentGateway
{
    public function __construct(private readonly StripeClient $stripe) {}

    public function createIntent(Order $order): PaymentIntent
    {
        $intent = $this->stripe->paymentIntents->create([
            'amount' => $order->total_cents,
            'currency' => strtolower($order->currency),
            /*
             * Cards only (Apple Pay and Google Pay are cards, so they show
             * too). Methods that take days to settle, like bank debits, would
             * outlive the 20-minute hold: expiry couldn't cancel them, and a
             * later failure would leave the piece held. (Stripe renamed the
             * old payment_method_types, which it now refuses with a 400.)
             */
            'allowed_payment_method_types' => ['card'],
            'metadata' => ['order_id' => (string) $order->id],
            // Stripe emails the buyer a receipt when the payment succeeds.
            'receipt_email' => $order->buyer_email,
        ], [
            /*
             * A retried request (e.g. after a network timeout) returns the
             * same PaymentIntent instead of creating a second one.
             */
            'idempotency_key' => "order-{$order->id}-payment-intent",
        ]);

        return new PaymentIntent($intent->id, (string) $intent->client_secret);
    }

    public function cancelIntent(string $intentId): void
    {
        try {
            $this->stripe->paymentIntents->cancel($intentId);
        } catch (InvalidRequestException $exception) {
            /*
             * Cancelling twice is fine; anything else (e.g. it already
             * succeeded) must stop the caller from releasing the hold.
             */
            if ($this->stripe->paymentIntents->retrieve($intentId)->status !== 'canceled') {
                throw $exception;
            }
        }
    }

    public function refund(string $intentId): void
    {
        try {
            $this->stripe->refunds->create(['payment_intent' => $intentId], [
                /*
                 * One refund per payment, however many times staff click
                 * Refund or the late-payment webhook is retried.
                 */
                'idempotency_key' => "refund-{$intentId}",
            ]);
        } catch (InvalidRequestException $exception) {
            /*
             * Stripe forgets idempotency keys after 24 hours; a later retry
             * gets this error instead, and the money is already back.
             */
            if ($exception->getStripeCode() !== 'charge_already_refunded') {
                throw $exception;
            }
        }
    }
}
