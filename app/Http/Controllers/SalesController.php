<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\SaleRow;
use App\Enums\AuditAction;
use App\Enums\OrderStatus;
use App\Http\Requests\ShipOrderRequest;
use App\Models\Order;
use App\Services\AuditLog;
use App\Services\OrderService;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff view of paid orders: ship them, refund them. Orders that never got
 * paid (pending or cancelled) aren't sales and aren't listed.
 */
final class SalesController extends Controller
{
    public function index(): Response
    {
        $orders = Order::with(['items', 'shipment', 'payment'])
            ->whereNotIn('status', [OrderStatus::Pending, OrderStatus::Cancelled])
            ->latest('placed_at')
            ->paginate(20)
            ->through(fn (Order $order): SaleRow => SaleRow::fromOrder($order));

        return Inertia::render('sales/Index', ['orders' => $orders]);
    }

    public function ship(ShipOrderRequest $request, Order $order, OrderService $orders, AuditLog $audit): RedirectResponse
    {
        $trackingNumber = $request->string('tracking_number')->value();

        return $this->attempt(
            function () use ($orders, $order, $audit, $trackingNumber): void {
                $orders->ship($order, $trackingNumber);
                $audit->record(AuditAction::OrderShipped, $order, self::orderLabel($order), ['tracking number' => [null, $trackingNumber]]);
            },
            'Marked shipped. The buyer has been emailed the tracking number.',
        );
    }

    public function refund(Order $order, OrderService $orders, AuditLog $audit): RedirectResponse
    {
        return $this->attempt(
            function () use ($orders, $order, $audit): void {
                $orders->refund($order);
                $audit->record(AuditAction::OrderRefunded, $order, self::orderLabel($order), [
                    'amount' => [null, '$'.number_format($order->total_cents / 100, 2)],
                ]);
            },
            'Refunded. The buyer has been emailed.',
        );
    }

    /**
     * How an order reads in the audit trail: "Order 12 (Owl)".
     */
    private static function orderLabel(Order $order): string
    {
        $piece = $order->items()->firstOrFail()->name_snapshot;

        return "Order {$order->id} ({$piece})";
    }

    /**
     * A refused move (e.g. a second click after the order already shipped)
     * comes back as an error toast instead of an error page.
     *
     * @param  Closure(): void  $action
     */
    private function attempt(Closure $action, string $success): RedirectResponse
    {
        try {
            $action();
            Inertia::flash('toast', ['type' => 'success', 'message' => $success]);
        } catch (DomainException) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'That order has changed since this page loaded. Nothing was done.']);
        }

        return redirect()->back();
    }
}
