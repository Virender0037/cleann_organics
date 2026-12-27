<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\OrderCancellation;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Services\Shipping\Exceptions\NimbusPostRejected;
use App\Services\Shipping\FulfilmentNotAllowed;
use App\Services\Shipping\FulfilmentService;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cancelling an order, or some of its items. A request changes nothing; approval does everything in one transaction:
 * stock back once, totals, and a refund request if money was received.
 *
 * A booked courier shipment has to be cancelled at NimbusPost first, which no transaction can undo. So the request is
 * saved as "processing" and committed before NimbusPost is asked. Whatever happens next (a refusal, no answer, a crash
 * after NimbusPost agreed), recover() finishes or reopens it from what NimbusPost reports.
 */
class CancellationService
{
    private const CANCELLABLE = ['pending', 'confirmed', 'packed'];

    public function __construct(private OrderPolicies $policies, private StockService $stock, private RefundService $refunds, private FulfilmentService $fulfilment) {}

    /** Why a customer cannot ask to cancel this order, or null when they can. */
    public function customerBlockedReason(Order $order): ?string
    {
        return match (true) {
            ! $this->policies->on('customer_cancellation') => 'Online cancellation is not available. Please contact us.',
            ! $this->policies->on($order->payment_method === 'cod' ? 'cancel_cod' : 'cancel_prepaid') => 'This order cannot be cancelled online. Please contact us.',
            ! in_array($order->order_status, $this->policies->customerCancelStatuses(), true) => 'This order can no longer be cancelled online.',
            default => $this->blockedReason($order),
        };
    }

    public function blockedReason(Order $order): ?string
    {
        return match (true) {
            $order->order_status === 'cancelled' => 'This order is already cancelled.',
            ! in_array($order->order_status, self::CANCELLABLE, true) => 'This order has already shipped. Use a return instead.',
            OrderCancellation::where('open_order_id', $order->id)->exists() => 'A cancellation request for this order is already open.',
            default => null,
        };
    }

    /**
     * Opens a request.
     *
     * @param  array<int, int>  $units  order item id => units to cancel; empty = the whole order
     */
    public function request(Order $order, string $reason, User $by, bool $asStaff, array $units = []): OrderCancellation
    {
        try {
            return DB::transaction(function () use ($order, $reason, $by, $asStaff, $units) {
                $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                $order->load('items');

                if ($blocked = $asStaff ? $this->blockedReason($order) : $this->customerBlockedReason($order)) {
                    throw new NotAllowed($blocked);
                }

                $units = $this->chosenUnits($order, $units);
                $cancellation = OrderCancellation::create([
                    'order_id' => $order->id, 'open_order_id' => $order->id, 'scope' => $units ? 'partial' : 'full', 'status' => OrderCancellation::REQUESTED, 'reason' => $reason,
                    'requested_by_type' => $asStaff ? 'staff' : 'customer', 'requested_by' => $by->id, 'requester_name' => $by->name,
                ]);

                $amounts = new LineAmounts($order);

                foreach ($units as $itemId => $quantity) {
                    $value = $amounts->forUnits($itemId, $quantity);
                    $cancellation->items()->create(['order_item_id' => $itemId, 'quantity' => $quantity, 'gross_paise' => $value['gross'], 'discount_paise' => $value['discount'], 'tax_paise' => $value['tax'], 'net_paise' => $value['net']]);
                }

                return $cancellation;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new NotAllowed('A cancellation request for this order is already open.');
        }
    }

    public function reject(OrderCancellation $cancellation, User $by, string $why): OrderCancellation
    {
        return $this->locked($cancellation, function (OrderCancellation $cancellation) use ($by, $why) {
            if ($cancellation->status !== OrderCancellation::REQUESTED) {
                throw new NotAllowed('This request is already decided or in progress.');
            }

            $cancellation->update(['status' => OrderCancellation::REJECTED, 'open_order_id' => null, 'decided_by' => $by->id, 'decider_name' => $by->name, 'decided_at' => now(), 'decision_note' => $why]);
        });
    }

    public function approve(OrderCancellation $cancellation, User $by): OrderCancellation
    {
        $shipment = null;

        $cancellation = $this->locked($cancellation, function (OrderCancellation $cancellation, Order $order) use ($by, &$shipment) {
            if ($cancellation->status !== OrderCancellation::REQUESTED) {
                throw new NotAllowed($cancellation->status === OrderCancellation::PROCESSING ? 'This cancellation is already in progress.' : 'This request is already decided.');
            }

            $this->mustStillBeCancellable($order);
            $cancellation->fill(['decided_by' => $by->id, 'decider_name' => $by->name]);
            $shipment = Shipment::where('active_order_id', $order->id)->lockForUpdate()->first();

            if ($shipment === null) {
                $this->finish($cancellation, $order);

                return;
            }

            if ($cancellation->scope === 'partial') {
                throw new NotAllowed('A courier shipment is already booked for the whole parcel. Cancel the shipment first, then approve this request.');
            }

            if (! $shipment->isCancellable()) {
                throw new NotAllowed(in_array($shipment->status, [Shipment::CREATING, Shipment::CREATION_UNCONFIRMED], true)
                    ? 'A courier shipment is being booked right now or was not confirmed. Settle the shipment on the order page first.'
                    : 'The courier already has this parcel, so the order can no longer be cancelled.');
            }

            // Saved before the courier is asked: this survives a crash and blocks everything else on the order meanwhile.
            $cancellation->fill(['status' => OrderCancellation::PROCESSING, 'shipment_id' => $shipment->id, 'courier_state' => 'asked', 'courier_asked_at' => now()])->save();
        });

        return $shipment === null ? $cancellation : $this->askCourier($cancellation, $shipment);
    }

    /**
     * Finishes a cancellation that got stuck between NimbusPost and the shop. Asks NimbusPost what the shipment is now;
     * if it is still booked, it may be asked to cancel again ($retry): cancelling twice does no harm.
     */
    public function recover(OrderCancellation $cancellation, bool $retry = false): OrderCancellation
    {
        $cancellation->refresh();

        if ($cancellation->status !== OrderCancellation::PROCESSING) {
            return $cancellation;
        }

        $shipment = $cancellation->shipment;

        if ($shipment && $shipment->status !== Shipment::CANCELLED) {
            if ($shipment->isTrackable()) {
                try {
                    $shipment = $this->fulfilment->refreshTracking($shipment);
                } catch (Throwable $e) {
                    throw new NotAllowed('NimbusPost could not be asked right now. Nothing was changed; try again later.', previous: $e);
                }
            }

            if ($shipment->status !== Shipment::CANCELLED) {
                if ($shipment->isCancellable()) {
                    return $retry ? $this->askCourier($cancellation, $shipment) : $cancellation;
                }

                return $this->reopen($cancellation, 'refused', 'The courier already has this parcel.');
            }
        }

        return $this->complete($cancellation);
    }

    // ------------------------------------------------------------------ internals

    private function askCourier(OrderCancellation $cancellation, Shipment $shipment): OrderCancellation
    {
        try {
            $this->fulfilment->cancel($shipment);
        } catch (NimbusPostRejected|FulfilmentNotAllowed $e) {
            return $this->reopen($cancellation, 'refused', 'NimbusPost refused to cancel the shipment: '.$e->getMessage());
        } catch (Throwable $e) {
            // No answer, or our own database failed after NimbusPost agreed. Either way NimbusPost knows; we ask it later.
            Log::warning('cancellation.courier_unknown', ['cancellation' => $cancellation->id, 'exception' => $e::class]);

            return $this->locked($cancellation, function (OrderCancellation $cancellation) {
                if ($cancellation->status === OrderCancellation::PROCESSING) {
                    $cancellation->update(['courier_state' => 'unknown']);
                }
            });
        }

        return $this->complete($cancellation);
    }

    private function complete(OrderCancellation $cancellation): OrderCancellation
    {
        return $this->locked($cancellation, function (OrderCancellation $cancellation, Order $order) {
            if ($cancellation->status === OrderCancellation::PROCESSING) {
                $cancellation->courier_state = $cancellation->shipment_id ? 'confirmed' : null;
                $this->finish($cancellation, $order);
            }
        });
    }

    private function reopen(OrderCancellation $cancellation, string $state, string $note): OrderCancellation
    {
        return $this->locked($cancellation, function (OrderCancellation $cancellation) use ($state, $note) {
            if ($cancellation->status === OrderCancellation::PROCESSING) {
                $cancellation->update(['status' => OrderCancellation::REQUESTED, 'courier_state' => $state, 'decided_by' => null, 'decider_name' => null, 'decision_note' => mb_substr($note, 0, 500)]);
            }
        });
    }

    /** Inside the locked transaction: the only place where an order is cancelled. */
    private function finish(OrderCancellation $cancellation, Order $order): void
    {
        $this->mustStillBeCancellable($order);
        $payment = $order->payment;
        $paid = $payment && $payment->status === 'paid';
        $order->load('items');

        if ($cancellation->scope === 'partial') {
            $refund = $this->takeOutUnits($cancellation, $order, $payment, (bool) $paid);
        } else {
            foreach ($order->items->whereNotNull('product_variant_id')->sortBy('product_variant_id') as $item) {
                $this->putBack($cancellation, $order, $item, (int) $item->quantity);
            }

            $order->forceFill(['order_status' => 'cancelled', 'cancelled_at' => now(), 'cancellation_reason' => $cancellation->reason])->save();
            $refund = $paid ? $this->refunds->refundable($payment) : 0;
        }

        if ($refund > 0) {
            $this->refunds->request($payment, $refund, 'cancellation', $cancellation->scope === 'partial' ? 'Items cancelled' : 'Order cancelled', 'cancellation:'.$cancellation->id, null, ['cancellation' => $cancellation]);
        }

        $cancellation->fill(['status' => OrderCancellation::APPROVED, 'open_order_id' => null, 'decided_at' => now(), 'refund_paise' => max(0, $refund), 'decision_note' => null])->save();
    }

    /**
     * Partial: the order becomes what is left of it; what the customer originally ordered stays in original_totals and
     * in each line's cancelled_quantity. Shipping is not touched: whether it changes is the owner's decision.
     *
     * @return int paise to refund
     */
    private function takeOutUnits(OrderCancellation $cancellation, Order $order, ?Payment $payment, bool $paid): int
    {
        $lines = $cancellation->items->sortBy(fn ($line) => $order->items->firstWhere('id', $line->order_item_id)?->product_variant_id);
        $order->original_totals ??= $order->only(['subtotal', 'discount_amount', 'shipping_amount', 'tax_amount', 'grand_total']);
        $sum = ['gross' => 0, 'discount' => 0, 'tax' => 0, 'net' => 0];
        $left = $order->items->sum('quantity') - $lines->sum('quantity');

        if ($left <= 0) {
            throw new NotAllowed('That is everything that is left of the order. Cancel the whole order instead.');
        }

        foreach ($lines as $line) {
            /** @var OrderItem $item */
            $item = $order->items->firstWhere('id', $line->order_item_id);

            if (! $item || $line->quantity > $item->quantity) {
                throw new NotAllowed('The order has changed since this request. Reject it and make a new one.');
            }

            $item->forceFill([
                'quantity' => $item->quantity - $line->quantity, 'cancelled_quantity' => $item->cancelled_quantity + $line->quantity,
                'total_price' => Money::rupees(Money::paise($item->total_price) - $line->gross_paise), 'tax_amount' => Money::rupees(max(0, Money::paise($item->tax_amount) - $line->tax_paise)),
            ])->save();
            $this->putBack($cancellation, $order, $item, $line->quantity);

            foreach (array_keys($sum) as $part) {
                $sum[$part] += $line->{$part.'_paise'};
            }
        }

        $order->forceFill([
            'subtotal' => Money::rupees(Money::paise($order->subtotal) - $sum['gross']), 'discount_amount' => Money::rupees(max(0, Money::paise($order->discount_amount) - $sum['discount'])),
            'tax_amount' => Money::rupees(max(0, Money::paise($order->tax_amount) - $sum['tax'])), 'grand_total' => Money::rupees(Money::paise($order->grand_total) - $sum['net']),
        ])->save();

        if ($paid) {
            return min($sum['net'], $this->refunds->refundable($payment));
        }

        // Nothing received yet (COD, bank transfer): the customer now owes the new total.
        $payment?->forceFill(['amount' => $order->grand_total])->save();

        return 0;
    }

    private function putBack(OrderCancellation $cancellation, Order $order, OrderItem $item, int $units): void
    {
        if ($units > 0 && $item->product_variant_id) {
            $this->stock->change($item->product_variant_id, $units, 'cancellation', [
                'order_id' => $order->id, 'reason' => 'Order '.$order->order_number.' cancelled', 'once_key' => "cancellation:{$cancellation->id}:{$item->id}",
            ]);
        }
    }

    private function mustStillBeCancellable(Order $order): void
    {
        if (! in_array($order->order_status, self::CANCELLABLE, true)) {
            throw new NotAllowed($order->order_status === 'cancelled' ? 'This order is already cancelled.' : 'This order has already shipped. Use a return instead.');
        }
    }

    /** @return array<int, int> */
    private function chosenUnits(Order $order, array $units): array
    {
        $units = array_filter(array_map('intval', $units), fn (int $quantity) => $quantity !== 0);

        if ($units === []) {
            return [];
        }

        if (! $this->policies->on('partial_cancellation')) {
            throw new NotAllowed('Cancelling part of an order is switched off in Settings → Order policies.');
        }

        // A customer may be on the payment page for the old total right now.
        if ($order->payment_method === 'razorpay' && ! in_array($order->payment_status, Order::MONEY_RECEIVED, true)) {
            throw new NotAllowed('This order is waiting for an online payment of the full amount. Items can be cancelled once it is paid, or cancel the whole order.');
        }

        /** @var Collection<int, OrderItem> $items */
        $items = $order->items->keyBy('id');

        foreach ($units as $itemId => $quantity) {
            if (! $items->has($itemId) || $quantity < 0 || $quantity > $items[$itemId]->quantity) {
                throw new NotAllowed('Choose items and quantities that are still part of the order.');
            }
        }

        // Everything chosen is simply the whole order.
        return array_sum($units) === (int) $items->sum('quantity') ? [] : $units;
    }

    private function locked(OrderCancellation $cancellation, callable $work): OrderCancellation
    {
        return DB::transaction(function () use ($cancellation, $work) {
            Payment::where('order_id', $cancellation->order_id)->lockForUpdate()->get(['id']);
            $order = Order::whereKey($cancellation->order_id)->lockForUpdate()->firstOrFail();
            $current = OrderCancellation::whereKey($cancellation->id)->lockForUpdate()->firstOrFail();
            $work($current, $order);

            return $current->fresh();
        }, 3);
    }
}
