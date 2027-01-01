<?php

namespace App\Services\Orders;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderCancellation;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Services\Payment\RazorpayPaymentService;
use App\Services\Payment\RazorpayService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Online orders that were never paid. Placing one takes its items out of stock; when the time to pay is over they go
 * back, but only after Razorpay itself says that nothing was paid. An unclear answer changes nothing: the order is kept
 * and listed for a person. Cash on Delivery and bank transfer have no time limit and are never touched here.
 *
 * Lock order as everywhere: payment, order, coupon, variants. Razorpay is always asked before any lock is taken.
 */
class UnpaidOrders
{
    public const PAID = 'paid';

    public const RELEASED = 'released';

    public const KEPT = 'kept';

    public const SKIPPED = 'skipped';

    public const REASON = 'Not paid in time';

    private const MINUTES = [10, 1440];

    public function __construct(private OrderPolicies $policies, private StockService $stock, private RazorpayService $razorpay, private RazorpayPaymentService $payments) {}

    /** When an online order placed now has to be paid; null while the time limit is switched off. */
    public function deadline(): ?\DateTimeInterface
    {
        return $this->policies->on('unpaid_release') ? now()->addMinutes($this->minutes()) : null;
    }

    public function minutes(): int
    {
        return min(self::MINUTES[1], max(self::MINUTES[0], (int) $this->policies->all()['unpaid_minutes']));
    }

    /** Online orders waiting for money. Their items are out of stock until they are paid or released. */
    public static function waiting(): Builder
    {
        return Order::query()->where('payment_method', 'razorpay')->where('order_status', 'pending')->whereNotIn('payment_status', [...Order::MONEY_RECEIVED, 'refunded']);
    }

    /**
     * Asks Razorpay how an overdue order ended and acts on a clear answer. $by is set when a person asks; with a $note
     * that person may also release an order whose payment is unclear, but never one that Razorpay reports as captured.
     *
     * @return string one of PAID, RELEASED, KEPT, SKIPPED
     */
    public function settle(Order $order, ?User $by = null, ?string $note = null): string
    {
        $order = $order->fresh(['payment']);
        $payment = $order?->payment;

        if (! $payment || $order->payment_method !== 'razorpay') {
            return self::SKIPPED;
        }

        if ($payment->status === 'paid') {
            return self::PAID;
        }

        // Without a time limit (older orders) only a person may decide.
        if ($order->order_status !== 'pending' || ! ($order->payment_expires_at ? $order->payment_expires_at->isPast() : $by !== null)) {
            return self::SKIPPED;
        }

        [$state, $why] = $this->ask($payment);

        if ($state === 'captured') {
            return $this->payments->reconcile($order) ? self::PAID : $this->keep($order, 'Razorpay reports a payment that could not be accepted. Compare the amount in the Razorpay Dashboard.');
        }

        if ($state !== 'unpaid' && ($by === null || blank($note))) {
            return $this->keep($order, $why);
        }

        return $this->release($order, $payment->gateway_order_id, $by, $note);
    }

    /** True when Razorpay could not be asked at all (as opposed to an unclear payment). */
    public bool $noAnswer = false;

    /** @return array{0: 'unpaid'|'captured'|'unclear', 1: ?string} */
    private function ask(Payment $payment): array
    {
        $this->noAnswer = false;

        if (! $payment->gateway_order_id) {
            return ['unpaid', null]; // never reached Razorpay, so there was nothing to pay
        }

        $mode = $this->payments->modeOf($payment);

        if (! $this->razorpay->canProcess($mode)) {
            return ['unclear', 'Razorpay cannot be asked: the keys for this payment are missing.'];
        }

        try {
            $attempts = collect($this->razorpay->fetchOrderPayments($payment->gateway_order_id, $mode))->map(fn (array $attempt) => $attempt['status'] ?? null);
        } catch (Throwable) {
            $this->noAnswer = true;

            return ['unclear', 'Razorpay did not answer. It is asked again automatically.'];
        }

        return match (true) {
            $attempts->contains('captured') => ['captured', null],
            $attempts->contains('authorized') => ['unclear', 'The bank approved a payment that Razorpay has not collected yet.'],
            $attempts->contains('created') => ['unclear', 'A payment was started and Razorpay does not know yet how it ended.'],
            $attempts->contains('refunded') => ['unclear', 'This order was paid and refunded in the Razorpay Dashboard.'],
            $attempts->every(fn ($status) => $status === 'failed') => ['unpaid', null],
            default => ['unclear', 'Razorpay gave an answer the shop does not know.'],
        };
    }

    private function keep(Order $order, ?string $why): string
    {
        // Only while it is still open: a payment may have arrived since.
        self::waiting()->whereKey($order->id)->update(['payment_review' => $why, 'payment_checked_at' => now()]);

        return self::KEPT;
    }

    private function release(Order $order, ?string $askedAbout, ?User $by, ?string $note): string
    {
        $result = DB::transaction(function () use ($order, $askedAbout, $by, $note) {
            $payment = Payment::where('order_id', $order->id)->lockForUpdate()->firstOrFail();
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($payment->status === 'paid') {
                return self::PAID;
            }

            if ($order->order_status !== 'pending') {
                return self::SKIPPED;
            }

            // Razorpay was asked about another payment page than the one that is open now.
            if ($payment->gateway_order_id !== $askedAbout) {
                return $this->keep($order, 'The payment page was opened again during the check.');
            }

            if (OrderCancellation::where('open_order_id', $order->id)->exists() || Shipment::where('active_order_id', $order->id)->exists()) {
                return $this->keep($order, 'A cancellation request or a shipment is open for this order. Decide that first.');
            }

            $this->couponUse($order, -1);

            foreach ($this->units($order) as $item) {
                $this->stock->change($item->product_variant_id, (int) $item->quantity, 'expiry', [
                    'order_id' => $order->id, 'reason' => 'Order '.$order->order_number.' was not paid in time', 'once_key' => "expiry:{$order->id}:{$item->id}",
                ]);
            }

            $now = now();
            $order->forceFill([
                'order_status' => 'cancelled', 'cancelled_at' => $now, 'expired_at' => $now, 'payment_checked_at' => $now, 'payment_review' => null,
                'cancellation_reason' => mb_substr(self::REASON.($by ? ', released by '.$by->name.($note ? ': '.$note : '') : ''), 0, 250),
            ])->save();

            return self::RELEASED;
        }, 3);

        if ($result === self::RELEASED) {
            Log::info('orders.unpaid_released', ['order_id' => $order->id, 'by' => $by?->id]);
        }

        return $result;
    }

    /**
     * Money for an expired order arrived after all. Called inside markCaptured()'s transaction, with payment and order
     * locked. Takes the items out of stock again if every one of them is still there; otherwise nothing changes and the
     * caller asks for a refund.
     */
    public function reopen(Order $order): bool
    {
        if (! $order->isExpired()) {
            return false;
        }

        $items = $this->units($order);
        $needed = $items->groupBy('product_variant_id')->map->sum('quantity');

        if ($items->count() !== $order->items()->count()) {
            return false; // a variant was deleted for good
        }

        $this->couponUse($order, 1);

        foreach ($needed as $variantId => $quantity) {
            $variant = ProductVariant::lockForUpdate()->find($variantId);

            if (! $variant || ! $variant->isPurchasable() || $variant->stock_quantity < $quantity) {
                $this->couponUse($order, -1);

                return false;
            }
        }

        foreach ($items as $item) {
            $this->stock->change($item->product_variant_id, -(int) $item->quantity, 'sale', [
                'order_id' => $order->id, 'reason' => 'Order '.$order->order_number.' was paid late', 'once_key' => "reopen:{$order->id}:{$item->id}",
            ]);
        }

        $order->forceFill(['order_status' => 'confirmed', 'confirmed_at' => now(), 'cancelled_at' => null, 'cancellation_reason' => null, 'payment_review' => null])->save();
        Log::info('orders.reopened_after_late_payment', ['order_id' => $order->id]);

        return true;
    }

    /** One line after the other, always by variant, so two orders can never wait for each other. */
    private function units(Order $order)
    {
        return $order->items()->whereNotNull('product_variant_id')->orderBy('product_variant_id')->orderBy('id')->get();
    }

    /** An order that was never paid must not use up a voucher. */
    private function couponUse(Order $order, int $change): void
    {
        $coupon = $order->coupon_id ? Coupon::lockForUpdate()->find($order->coupon_id) : null;
        $coupon?->forceFill(['used_count' => max(0, $coupon->used_count + $change)])->save();
    }
}
