<?php

namespace App\Services\Payment;

use App\Models\DuplicatePayment;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Orders\RefundService;
use App\Services\Orders\UnpaidOrders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * All state transitions for a Razorpay-backed Payment go through here, and
 * every one of them is idempotent: the checkout "success" redirect, the
 * webhook, and (if the customer reloads the pay page) a second manual
 * attempt can all call the same method for the same order without double
 * -processing it. The rule that makes that safe is simple and applied
 * everywhere below: once a payment is 'paid', nothing here downgrades or
 * overwrites it again.
 */
class RazorpayPaymentService
{
    public const CURRENCY = 'INR';

    public const CAPTURE_OK = 'captured';

    public const CAPTURE_ALREADY_PAID = 'already_paid';

    public const CAPTURE_ORDER_MISMATCH = 'order_mismatch';

    public const CAPTURE_AMOUNT_MISMATCH = 'amount_mismatch';

    /** A second, different Razorpay payment was captured for an order that was already paid — needs a refund review. */
    public const CAPTURE_DUPLICATE = 'duplicate_capture';

    /**
     * The only gateway fields ever persisted into payments.meta. Razorpay's payment entity also carries the
     * customer's email, phone, VPA, card/bank details and notes — none of that is stored.
     */
    private const SAFE_META_KEYS = ['id', 'order_id', 'status', 'method', 'amount', 'currency', 'captured', 'error_code', 'error_reason', 'created_at'];

    public function __construct(private readonly RazorpayService $razorpay) {}

    /**
     * Ensures the order's Payment row has a live Razorpay order to pay
     * against, creating one if it's missing (first attempt, or a previous
     * attempt never reached Razorpay). Reuses the existing gateway_order_id
     * on a retry rather than minting a new one — Razorpay accepts repeated
     * checkout attempts against the same order id until it's paid.
     *
     * @throws RuntimeException bubbled up from RazorpayService::createOrder()
     */
    public function ensureGatewayOrder(Order $order): Payment
    {
        /** @var Payment $payment */
        $payment = $order->payment()->firstOrFail();

        // Cancelled, or expired a moment ago: its items are back in stock and may be sold.
        if ($order->newQuery()->whereKey($order->getKey())->value('order_status') === 'cancelled') {
            throw new RuntimeException('This order is closed and can no longer be paid.');
        }

        if ($payment->gateway_order_id && $this->modeForNextAttempt($payment) === $this->modeOf($payment)) {
            return $payment;
        }

        $previousGatewayOrderId = $payment->gateway_order_id;

        $gatewayOrder = $this->razorpay->createOrder(
            receipt: $order->order_number,
            amountInPaise: $this->expectedAmountInPaise($payment),
        );

        // Written only if no other tab got here first (and nothing was paid meanwhile): overwriting its Razorpay order
        // id would leave that tab paying against an order we no longer recognise.
        Payment::query()
            ->whereKey($payment->getKey())
            ->where('status', '!=', 'paid')
            ->where('gateway_order_id', $previousGatewayOrderId) // null → "is null"
            ->update([
                'gateway_order_id' => $gatewayOrder['id'],
                'gateway_mode' => $gatewayOrder['_mode'] ?? $this->razorpay->mode(),
                'gateway_key_id' => $gatewayOrder['_key_id'] ?? null,
            ]);

        return $payment->fresh();
    }

    /**
     * The mode the customer's next attempt at this payment is made in: the mode it was started in, except that an
     * unpaid Test Mode payment moves to Live Mode once the shop is live. Otherwise a customer returning to an old
     * order would be shown a test checkout, "pay" nothing, and be left with an order that can never ship.
     */
    public function modeForNextAttempt(Payment $payment): string
    {
        $current = $this->razorpay->mode();

        return $payment->gateway_order_id && $current !== 'live' ? $this->modeOf($payment) : $current;
    }

    /**
     * The Razorpay mode a payment belongs to: the one it was created in. Payments from before modes were recorded
     * were made with the .env key; without one, the current mode is the only clue left.
     */
    public function modeOf(Payment $payment): string
    {
        if (in_array($payment->gateway_mode, RazorpayConfig::MODES, true)) {
            return $payment->gateway_mode;
        }

        return app(RazorpayConfig::class)->legacyMode() ?? $this->razorpay->mode();
    }

    /**
     * Reduces a Razorpay payment entity to the non-PII fields we keep for support/audit: ids, status, method,
     * amount, currency, error code, event name and Razorpay's timestamp.
     *
     * @param  array<string, mixed>  $entity  A Razorpay payment entity (webhook payload or API response).
     * @return array<string, mixed>
     */
    public static function gatewayMeta(array $entity, ?string $event = null): array
    {
        $meta = array_intersect_key($entity, array_flip(self::SAFE_META_KEYS));
        $meta = array_filter($meta, fn ($value) => is_scalar($value) || $value === null);

        if ($event !== null) {
            $meta['event'] = $event;
        }

        $meta['recorded_at'] = now()->toIso8601String();

        return $meta;
    }

    /**
     * Asks Razorpay whether any payment against this order's Razorpay order has already been captured, and if so
     * marks it paid through markCaptured() — with Razorpay's own amount/currency, under the same strict checks.
     * Called before showing the Pay button again, so a customer whose UPI-app payment went through (but whose tab
     * reloaded before Checkout.js reported back) is not asked to pay twice. Any Razorpay error simply returns
     * false: nothing is ever marked paid without Razorpay's confirmation.
     *
     * @return bool True when the order's payment is (now) paid.
     */
    public function reconcile(Order $order): bool
    {
        $payment = $order->payment()->first();

        if (! $payment) {
            return false;
        }

        if ($payment->status === 'paid') {
            return true;
        }

        // A pending payment is reconciled with the credentials of its own mode, even if Razorpay has since been
        // switched off or to the other mode: an existing payment must always be able to settle.
        $mode = $this->modeOf($payment);

        if (! $payment->gateway_order_id || ! $this->razorpay->canProcess($mode)) {
            return false;
        }

        try {
            $gatewayPayments = $this->razorpay->fetchOrderPayments($payment->gateway_order_id, $mode);
        } catch (\Throwable $e) {
            return false;
        }

        $paid = false;

        foreach ($gatewayPayments as $gatewayPayment) {
            if (($gatewayPayment['status'] ?? null) !== 'captured' || empty($gatewayPayment['id'])) {
                // 'authorized' is not money in our account yet: payment_capture=1 makes Razorpay capture it, and the
                // payment.captured / order.paid webhook (or the next reconcile) settles it.
                continue;
            }

            if (isset($gatewayPayment['order_id']) && $gatewayPayment['order_id'] !== $payment->gateway_order_id) {
                continue;
            }

            $result = $this->markCaptured(
                $order,
                (string) $gatewayPayment['id'],
                $payment->gateway_order_id,
                null,
                is_numeric($gatewayPayment['amount'] ?? null) ? (int) $gatewayPayment['amount'] : -1,
                (string) ($gatewayPayment['currency'] ?? ''),
                self::gatewayMeta($gatewayPayment, 'reconcile'),
            );

            $paid = $paid || in_array($result, [self::CAPTURE_OK, self::CAPTURE_ALREADY_PAID, self::CAPTURE_DUPLICATE], true);
        }

        if ($paid) {
            Log::info('razorpay.reconciled', ['order_id' => $order->id]);
        }

        return $paid;
    }

    /** What we charge for this payment, in paise — always derived from our stored amount, never from a request. */
    public function expectedAmountInPaise(Payment $payment): int
    {
        return (int) round(((float) $payment->amount) * 100);
    }

    /**
     * Marks the payment paid only when Razorpay's reported amount (in paise) and currency exactly match what we
     * charged. The amount comes from the signed webhook payload or from Razorpay's API — never from the browser.
     *
     * @param  int  $paidAmountInPaise  As reported by Razorpay (smallest currency unit).
     * @param  array<string, mixed>  $meta  Gateway details for support/audit — always reduced to gatewayMeta()'s
     *                                      non-PII fields before it is stored.
     * @return string One of the CAPTURE_* constants.
     */
    public function markCaptured(Order $order, string $gatewayPaymentId, ?string $gatewayOrderId, ?string $signature, int $paidAmountInPaise, string $currency, array $meta = []): string
    {
        $meta = $meta ? self::sanitizeMeta($meta) : [];

        return DB::transaction(function () use ($order, $gatewayPaymentId, $gatewayOrderId, $signature, $paidAmountInPaise, $currency, $meta) {
            /** @var Payment $payment */
            $payment = $order->payment()->lockForUpdate()->firstOrFail();
            // Read again under the lock: a cancellation may have finished since the caller loaded the order.
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($payment->status === 'paid') {
                // A paid record without a Razorpay id (marked paid another way) counts as different, too.
                if ($gatewayPaymentId !== $payment->gateway_payment_id) {
                    // A DIFFERENT Razorpay payment was captured for an order we already marked paid (e.g. the
                    // customer paid twice from two tabs/apps). The paid record is left exactly as it is; the extra
                    // payment is logged and listed on the admin payment page for a refund review.
                    return $this->recordDuplicateCapture($payment, $gatewayPaymentId, $paidAmountInPaise, $currency, $meta['event'] ?? null);
                }

                // Already captured by an earlier call (browser callback,
                // webhook, or a retried webhook delivery) — no-op.
                return self::CAPTURE_ALREADY_PAID;
            }

            if ($gatewayOrderId && $payment->gateway_order_id && $payment->gateway_order_id !== $gatewayOrderId) {
                Log::warning('razorpay.capture_order_mismatch', [
                    'order_id' => $order->id,
                    'expected_gateway_order_id' => $payment->gateway_order_id,
                    'received_gateway_order_id' => $gatewayOrderId,
                ]);

                return self::CAPTURE_ORDER_MISMATCH;
            }

            $expected = $this->expectedAmountInPaise($payment);

            if ($paidAmountInPaise !== $expected || strtoupper($currency) !== self::CURRENCY) {
                // Never mark paid on a mismatch. Left pending (not failed) so it stays visible for a manual review —
                // money may have moved, and only a person should decide on a refund or a top-up.
                Log::error('razorpay.amount_mismatch', [
                    'order_id' => $order->id,
                    'gateway_payment_id' => $gatewayPaymentId,
                    'expected_paise' => $expected,
                    'received_paise' => $paidAmountInPaise,
                    'received_currency' => $currency,
                ]);

                $payment->update([
                    'failure_reason' => "Amount mismatch on Razorpay payment {$gatewayPaymentId}: received {$paidAmountInPaise} paise {$currency}, expected {$expected} paise ".self::CURRENCY.'. Needs manual review.',
                    'meta' => $meta ?: $payment->meta,
                ]);

                return self::CAPTURE_AMOUNT_MISMATCH;
            }

            // Paid after the time limit: the order goes on if its items are still there, before anyone is told about it.
            $order->isExpired() && app(UnpaidOrders::class)->reopen($order);

            $payment->update([
                'status' => 'paid',
                'gateway_mode' => $this->modeOf($payment), // recorded for good: a Test payment must never ship
                'transaction_id' => $gatewayPaymentId,
                'gateway_payment_id' => $gatewayPaymentId,
                'gateway_signature' => $signature,
                'meta' => $meta ?: $payment->meta,
                'paid_at' => now(),
                'failure_reason' => null,
            ]);

            $order->forceFill(['payment_status' => 'paid', 'payment_review' => null])->save();

            if ($order->order_status === 'pending') {
                $order->forceFill([
                    'order_status' => 'confirmed',
                    'confirmed_at' => now(),
                ])->save();
            }

            // The money arrived after the order was cancelled: it has to go back.
            if ($order->order_status === 'cancelled') {
                app(RefundService::class)->requestForLatePayment($payment);
            }

            Log::info('razorpay.payment_captured', [
                'order_id' => $order->id,
                'gateway_payment_id' => $gatewayPaymentId,
            ]);

            return self::CAPTURE_OK;
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $meta  Reduced to gatewayMeta()'s non-PII fields before it is stored.
     */
    public function markFailed(Order $order, string $reason, array $meta = []): void
    {
        $meta = $meta ? self::sanitizeMeta($meta) : [];

        DB::transaction(function () use ($order, $reason, $meta) {
            /** @var Payment $payment */
            $payment = $order->payment()->lockForUpdate()->firstOrFail();

            if ($payment->status === 'paid') {
                // A late/duplicate failure notification for a payment that
                // has already succeeded by another path — never downgrade it.
                return;
            }

            $payment->update([
                'status' => 'failed',
                'failure_reason' => $reason,
                'meta' => $meta ?: $payment->meta,
            ]);

            $order->forceFill(['payment_status' => 'failed'])->save();

            Log::warning('razorpay.payment_failed', [
                'order_id' => $order->id,
                'reason' => $reason,
            ]);
        });
    }

    /**
     * The customer closed the Razorpay modal without paying. This is purely
     * a client-side event (no gateway attempt necessarily occurred), so it
     * only records the reason — it deliberately leaves status as 'pending'
     * rather than 'failed' so the customer can immediately retry from the
     * order page without looking like something broke.
     */
    public function markCancelled(Order $order, string $reason = 'Cancelled by customer before completing payment.'): void
    {
        DB::transaction(function () use ($order, $reason) {
            /** @var Payment $payment */
            $payment = $order->payment()->lockForUpdate()->firstOrFail();

            if ($payment->status === 'paid') {
                return;
            }

            $payment->update(['failure_reason' => $reason]);
        });

        Log::info('razorpay.payment_cancelled', ['order_id' => $order->id]);
    }

    /**
     * Must be called inside markCaptured()'s locked transaction. Idempotent per Razorpay payment id, so webhook
     * retries and reconciles never list the same extra payment twice.
     */
    private function recordDuplicateCapture(Payment $payment, string $gatewayPaymentId, int $amountInPaise, string $currency, ?string $source): string
    {
        $meta = is_array($payment->meta) ? $payment->meta : [];
        $duplicates = $meta['duplicate_captures'] ?? [];

        if (collect($duplicates)->contains(fn ($entry) => ($entry['gateway_payment_id'] ?? null) === $gatewayPaymentId)) {
            return self::CAPTURE_DUPLICATE;
        }

        Log::warning('razorpay.duplicate_capture', [
            'order_id' => $payment->order_id,
            'paid_gateway_payment_id' => $payment->gateway_payment_id,
            'duplicate_gateway_payment_id' => $gatewayPaymentId,
            'amount_paise' => $amountInPaise,
            'currency' => $currency,
        ]);

        $duplicates[] = [
            'gateway_payment_id' => $gatewayPaymentId,
            'amount_paise' => $amountInPaise,
            'currency' => strtoupper($currency),
            'source' => $source,
            'detected_at' => now()->toIso8601String(),
            'status' => 'refund_review',
        ];
        $meta['duplicate_captures'] = $duplicates;

        // Only meta changes: status, paid_at, transaction id and the order stay exactly as they were.
        $payment->forceFill(['meta' => $meta])->save();
        DuplicatePayment::firstOrCreate(['gateway_payment_id' => $gatewayPaymentId], [
            'payment_id' => $payment->id, 'order_id' => $payment->order_id, 'amount_paise' => $amountInPaise,
            'is_test' => $this->modeOf($payment) === 'test', 'received_at' => now(),
        ]);

        return self::CAPTURE_DUPLICATE;
    }

    /**
     * Callers may pass an already-reduced gatewayMeta() array or a raw entity; either way only the allow-listed
     * keys (plus event / recorded_at) are kept.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private static function sanitizeMeta(array $meta): array
    {
        $event = isset($meta['event']) && is_string($meta['event']) ? $meta['event'] : null;
        $clean = self::gatewayMeta($meta, $event);

        if (isset($meta['recorded_at']) && is_string($meta['recorded_at'])) {
            $clean['recorded_at'] = $meta['recorded_at'];
        }

        return $clean;
    }
}
