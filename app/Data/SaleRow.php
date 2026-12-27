<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use Illuminate\Contracts\Support\Arrayable;

/**
 * One order as the Sales page shows it (sales/Index.vue): who bought
 * what, the money, the shipment, and which buttons apply. A disputed
 * payment blocks shipping and refunds: the bank holds the money until the
 * dispute closes, and it's answered in Stripe. The items, shipment and
 * payment must be loaded.
 *
 * @implements Arrayable<string, int|string|bool|null|array<string, string>>
 */
final readonly class SaleRow implements Arrayable
{
    /**
     * @param  array<string, string>  $shippingAddress
     */
    public function __construct(
        public int $id,
        public string $status,
        public ?string $placedAt,
        public ?string $pieceName,
        public int $totalCents,
        public int $shippingCents,
        public string $buyerEmail,
        public array $shippingAddress,
        public ?string $serviceLevel,
        public ?string $trackingNumber,
        public bool $disputed,
        public bool $canShip,
        public bool $canRefund,
    ) {}

    public static function fromOrder(Order $order): self
    {
        $disputed = $order->payment?->status === PaymentStatus::Disputed;

        return new self(
            id: $order->id,
            status: $order->status->value,
            placedAt: $order->placed_at?->toIso8601String(),
            pieceName: $order->items->first()?->name_snapshot,
            totalCents: $order->total_cents,
            shippingCents: $order->shipping_cents,
            buyerEmail: $order->buyer_email,
            shippingAddress: $order->shipping_address,
            serviceLevel: $order->shipment?->service_level,
            trackingNumber: $order->shipment?->tracking_number,
            disputed: $disputed,
            canShip: ! $disputed && $order->status->canTransitionTo(OrderStatus::Fulfilled),
            canRefund: ! $disputed && $order->status->canTransitionTo(OrderStatus::Refunded),
        );
    }

    /**
     * @return array{disputed: bool, id: int, status: string, placed_at: ?string, piece_name: ?string, total_cents: int, shipping_cents: int, buyer_email: string, shipping_address: array<string, string>, service_level: ?string, tracking_number: ?string, can_ship: bool, can_refund: bool}
     */
    public function toArray(): array
    {
        return [
            'disputed' => $this->disputed,
            'id' => $this->id,
            'status' => $this->status,
            'placed_at' => $this->placedAt,
            'piece_name' => $this->pieceName,
            'total_cents' => $this->totalCents,
            'shipping_cents' => $this->shippingCents,
            'buyer_email' => $this->buyerEmail,
            'shipping_address' => $this->shippingAddress,
            'service_level' => $this->serviceLevel,
            'tracking_number' => $this->trackingNumber,
            'can_ship' => $this->canShip,
            'can_refund' => $this->canRefund,
        ];
    }
}
