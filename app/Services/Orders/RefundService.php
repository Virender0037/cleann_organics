<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\OrderCancellation;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\RefundEvent;
use App\Models\ReturnRequest;
use App\Models\User;
use App\Services\Payment\RazorpayPaymentService;
use App\Services\Payment\RazorpayService;
use App\Services\Payment\RefundOutcomeUnknown;
use App\Services\Payment\RefundRefused;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Every refund goes through here: request → approve → process. The payment row is locked for each step, so requests
 * made at the same moment are checked one after the other and can never add up to more than was paid.
 *
 * Sending through Razorpay cannot be undone by a database rollback, so "processing" is saved and committed BEFORE the
 * call. If the answer is lost the refund stays in "processing" with its amount held, and only Razorpay itself (webhook
 * or check()) can settle it. It is never sent a second time on a guess.
 *
 * Lock order everywhere: payment, order, then the rest.
 */
class RefundService
{
    /** Razorpay may list a new refund a little late: "not there" counts only after this. */
    private const SETTLE_MINUTES = 15;

    public function __construct(private RazorpayService $razorpay, private RazorpayPaymentService $payments, private OrderPolicies $policies) {}

    /** What can still be refunded of a payment, in paise. $gatewayPaymentId names an extra (duplicate) Razorpay payment. */
    public function refundable(Payment $payment, ?string $gatewayPaymentId = null): int
    {
        if ($gatewayPaymentId !== null) {
            $paid = (int) (collect($payment->meta['duplicate_captures'] ?? [])->firstWhere('gateway_payment_id', $gatewayPaymentId)['amount_paise'] ?? 0);
            $held = Refund::where('payment_id', $payment->id)->where('is_duplicate_payment', true)->where('gateway_payment_id', $gatewayPaymentId);
        } else {
            $paid = $payment->status === 'paid' ? Money::paise($payment->amount) : 0;
            $held = Refund::where('payment_id', $payment->id)->where('is_duplicate_payment', false);
        }

        return max(0, $paid - (int) $held->whereIn('status', Refund::HOLDING)->sum('amount_paise'));
    }

    /**
     * Opens a refund for approval. No money moves. The same $key again returns the refund that already exists.
     *
     * @param  array{return?: ReturnRequest, cancellation?: OrderCancellation, gateway_payment_id?: ?string}  $links
     */
    public function request(Payment $payment, int $amountPaise, string $source, string $reason, string $key, ?User $by = null, array $links = []): Refund
    {
        return DB::transaction(function () use ($payment, $amountPaise, $source, $reason, $key, $by, $links) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($existing = Refund::where('request_key', $key)->first()) {
                return $existing;
            }

            $duplicate = $links['gateway_payment_id'] ?? null;
            $left = $this->refundable($payment, $duplicate);

            if ($amountPaise <= 0) {
                throw new NotAllowed('Enter an amount above zero.');
            }

            if ($amountPaise > $left) {
                throw new NotAllowed($left === 0 ? 'Nothing is left to refund on this payment.' : 'Only '.Money::show($left).' can still be refunded on this payment.');
            }

            $gatewayPayment = $duplicate ?? $payment->gateway_payment_id;
            $refund = Refund::create([
                'refund_number' => $this->number(), 'request_key' => $key, 'order_id' => $payment->order_id, 'payment_id' => $payment->id,
                'return_id' => ($links['return'] ?? null)?->id, 'order_cancellation_id' => ($links['cancellation'] ?? null)?->id,
                'source' => $source, 'channel' => $payment->payment_method === 'razorpay' && filled($gatewayPayment) ? 'razorpay' : 'manual',
                'is_test' => $payment->isTestMode(), 'is_duplicate_payment' => $duplicate !== null, 'amount_paise' => $amountPaise,
                'status' => Refund::PENDING, 'reason' => $reason, 'gateway_payment_id' => $gatewayPayment,
                'requested_by' => $by?->id, 'requested_by_name' => $by?->name ?? 'System',
            ]);
            $this->log($refund, 'requested', $by, $reason);

            return $refund;
        }, 3);
    }

    public function approve(Refund $refund, User $by): Refund
    {
        return $this->step($refund, [Refund::PENDING], function (Refund $refund) use ($by) {
            if ($this->policies->on('refund_second_person') && $refund->requested_by !== null && (int) $refund->requested_by === $by->id) {
                throw new NotAllowed('Someone else has to approve a refund that you requested.');
            }

            $refund->update(['status' => Refund::APPROVED, 'approved_by' => $by->id, 'approved_by_name' => $by->name, 'approved_at' => now()]);
            $this->log($refund, 'approved', $by);
        }, 'Only a refund that is waiting for approval can be approved.');
    }

    public function reject(Refund $refund, User $by, string $why): Refund
    {
        return $this->step($refund, [Refund::PENDING, Refund::APPROVED, Refund::FAILED], function (Refund $refund) use ($by, $why) {
            $refund->update(['status' => Refund::REJECTED, 'failure_reason' => $why]);
            $this->log($refund, 'rejected', $by, $why);
        }, 'This refund can no longer be rejected.');
    }

    /** Records money that staff already sent by hand. Without a reference there is no refund. */
    public function recordPayout(Refund $refund, User $by, string $method, string $reference): Refund
    {
        return $this->step($refund, [Refund::APPROVED], function (Refund $refund) use ($by, $method, $reference) {
            if ($refund->channel !== 'manual') {
                throw new NotAllowed('This refund goes back through Razorpay.');
            }

            if (trim($reference) === '') {
                throw new NotAllowed('Enter the payout reference.');
            }

            $refund->fill(['payout_method' => $method, 'payout_reference' => $reference, 'processed_by' => $by->id, 'processed_by_name' => $by->name]);
            $this->settle($refund, 'processed', $by, 'Paid by '.str_replace('_', ' ', $method).', reference '.$reference);
        }, 'Approve this refund first.');
    }

    /** Sends an approved refund to Razorpay, once. */
    public function send(Refund $refund, User $by): Refund
    {
        if (! $this->policies->on('razorpay_refunds')) {
            throw new NotAllowed('Sending refunds through Razorpay is switched off in Settings → Order policies.');
        }

        $refund = $this->step($refund, [Refund::APPROVED], function (Refund $refund) use ($by) {
            if ($refund->channel !== 'razorpay') {
                throw new NotAllowed('This order was not paid through Razorpay. Pay the customer yourself and record the reference.');
            }

            $refund->update(['status' => Refund::PROCESSING, 'sent_at' => now(), 'outcome_unknown' => true, 'processed_by' => $by->id, 'processed_by_name' => $by->name]);
            $this->log($refund, 'sent', $by, 'Sent to Razorpay');
        }, 'Approve this refund first.');

        // Committed. From here on only Razorpay decides how it ended.
        try {
            $answer = $this->razorpay->refund($refund->gateway_payment_id, $refund->amount_paise, $refund->refund_number, $this->mode($refund));
        } catch (RefundRefused $e) {
            return $this->fail($refund, $e->getMessage(), 'razorpay');
        } catch (RefundOutcomeUnknown) {
            $this->log($refund, 'no_answer', null, 'Razorpay did not confirm. Check with Razorpay before doing anything else.');

            return $refund->fresh();
        }

        return $this->apply($refund, $answer, 'razorpay');
    }

    /**
     * Asks Razorpay how a sent refund ended. Sends nothing. A refund that Razorpay does not know, long enough after it
     * was sent, was never made: a person may then put it back to "approved" ($by), the scheduled check never does.
     */
    public function check(Refund $refund, ?User $by = null): Refund
    {
        if ($refund->status !== Refund::PROCESSING || $refund->channel !== 'razorpay') {
            throw new NotAllowed('Only a refund that is in progress at Razorpay can be checked.');
        }

        try {
            $found = collect($this->razorpay->refundsOf($refund->gateway_payment_id, $this->mode($refund)))->first(fn (array $entity) => self::matches($refund, $entity));
        } catch (Throwable $e) {
            throw new NotAllowed('Razorpay could not be asked right now. The refund stays as it is; try again later.', previous: $e);
        }

        if ($found) {
            return $this->apply($refund, $found, 'razorpay');
        }

        if ($by === null || $refund->sent_at->gt(now()->subMinutes(self::SETTLE_MINUTES))) {
            throw new NotAllowed('Razorpay does not list this refund yet. Check again '.self::SETTLE_MINUTES.' minutes after it was sent. Do not send it again.');
        }

        return $this->step($refund, [Refund::PROCESSING], function (Refund $refund) use ($by) {
            if ($refund->gateway_refund_id !== null) {
                throw new NotAllowed('Razorpay has already confirmed this refund.');
            }

            $refund->update(['status' => Refund::APPROVED, 'outcome_unknown' => false, 'sent_at' => null]);
            $this->log($refund, 'not_at_razorpay', $by, 'Razorpay has no refund with this number. It was not made and may be sent again.');
        }, 'This refund is no longer in progress.');
    }

    /** From the signed webhook. Also learns about refunds that someone made in the Razorpay Dashboard. */
    public function fromWebhook(string $event, array $entity, string $mode): string
    {
        $id = (string) ($entity['id'] ?? '');
        $gatewayPayment = (string) ($entity['payment_id'] ?? '');

        if ($id === '' || $gatewayPayment === '') {
            return 'ignored';
        }

        // Razorpay names the event; the entity can still say "pending" in it.
        $entity['status'] = $event === 'refund.processed' ? 'processed' : ($event === 'refund.failed' ? 'failed' : ($entity['status'] ?? 'pending'));
        $receipt = (string) ($entity['receipt'] ?? data_get($entity, 'notes.refund_number') ?? '');
        $refund = Refund::where('gateway_refund_id', $id)->first() ?? ($receipt !== '' ? Refund::where('refund_number', $receipt)->where('gateway_payment_id', $gatewayPayment)->first() : null);

        if ($refund) {
            if ($this->mode($refund) !== $mode) {
                return 'ignored';
            }

            $this->apply($refund, $entity, 'razorpay');

            return 'ok';
        }

        return $entity['status'] === 'processed' ? $this->recordOutsideRefund($gatewayPayment, $entity, $mode) : 'ignored';
    }

    /** What the refund says about an order whose payment arrives after it was cancelled: the money has to go back. */
    public function requestForLatePayment(Payment $payment): ?Refund
    {
        $left = $this->refundable($payment);

        return $left > 0 ? $this->request($payment, $left, 'late_payment', 'Payment received after the order was cancelled', 'late-payment:'.$payment->id) : null;
    }

    // ------------------------------------------------------------------ internals

    /** Applies what Razorpay says about one of our refunds. Safe to repeat and in any order. */
    private function apply(Refund $refund, array $entity, string $source): Refund
    {
        return $this->locked($refund, function (Refund $refund) use ($entity, $source) {
            if ($refund->status === Refund::PROCESSED) {
                return; // final: a late or repeated message changes nothing
            }

            $id = (string) ($entity['id'] ?? '');

            if ((int) ($entity['amount'] ?? -1) !== $refund->amount_paise || ($entity['payment_id'] ?? $refund->gateway_payment_id) !== $refund->gateway_payment_id) {
                Log::error('refund.mismatch', ['refund' => $refund->refund_number, 'gateway_refund_id' => $id]);
                $this->log($refund, 'mismatch', null, 'Razorpay reports a different amount or payment for this refund. Check it in the Razorpay Dashboard.', $source);

                return;
            }

            $refund->gateway_refund_id = $id ?: $refund->gateway_refund_id;
            $refund->outcome_unknown = false;

            match ($entity['status'] ?? null) {
                'processed' => $this->settle($refund, 'processed', null, 'Razorpay refund '.$id, $source),
                'failed' => $this->settle($refund, 'failed', null, 'Razorpay could not complete the refund.', $source),
                default => $this->accepted($refund, $id, $source),
            };
        });
    }

    private function accepted(Refund $refund, string $id, string $source): void
    {
        $news = $refund->isDirty('gateway_refund_id') || $refund->status !== Refund::PROCESSING;
        $refund->status = Refund::PROCESSING;
        $refund->save();

        if ($news) {
            $this->log($refund, 'accepted', null, 'Razorpay accepted refund '.$id.' and is processing it.', $source);
        }
    }

    private function fail(Refund $refund, string $why, string $source): Refund
    {
        return $this->locked($refund, function (Refund $refund) use ($why, $source) {
            // The webhook may have settled it while we were waiting for this answer.
            if ($refund->status === Refund::PROCESSING && $refund->gateway_refund_id === null) {
                $refund->outcome_unknown = false;
                $this->settle($refund, 'failed', null, $why, $source);
            }
        });
    }

    private function settle(Refund $refund, string $outcome, ?User $by, string $note, ?string $source = null): void
    {
        if ($outcome === 'failed' && $refund->status === Refund::FAILED) {
            $refund->save();

            return;
        }

        $refund->fill($outcome === 'processed'
            ? ['status' => Refund::PROCESSED, 'processed_at' => now(), 'failure_reason' => null]
            : ['status' => Refund::FAILED, 'failed_at' => now(), 'failure_reason' => $note])->save();
        $this->log($refund, $outcome, $by, $note, $source);

        if ($outcome === 'processed') {
            $this->updateOrder($refund);
        }
    }

    /** The order says what became of its money. The payment row itself is never rewritten. */
    private function updateOrder(Refund $refund): void
    {
        $order = Order::whereKey($refund->order_id)->lockForUpdate()->firstOrFail();

        if (! $refund->is_duplicate_payment) {
            $back = (int) Refund::where('payment_id', $refund->payment_id)->where('is_duplicate_payment', false)->processed()->sum('amount_paise');
            $order->forceFill(['payment_status' => $back >= Money::paise($refund->payment->amount) ? 'refunded' : 'partially_refunded'])->save();
        }

        if ($refund->return_id) {
            $return = ReturnRequest::whereKey($refund->return_id)->lockForUpdate()->first();

            if ($return && $return->status === 'refund_pending') {
                $return->update(['status' => 'refunded', 'refunded_at' => now(), 'refund_amount' => Money::rupees($refund->amount_paise)]);
            }
        }
    }

    /** Someone refunded in the Razorpay Dashboard: the money is gone, so the shop's figures must know. */
    private function recordOutsideRefund(string $gatewayPayment, array $entity, string $mode): string
    {
        $payment = Payment::where('gateway_payment_id', $gatewayPayment)->first();
        $duplicate = false;

        if (! $payment) {
            $payment = Payment::where('payment_method', 'razorpay')->where('meta', 'like', '%'.addcslashes($gatewayPayment, '%_\\').'%')->get()
                ->first(fn (Payment $row) => collect($row->meta['duplicate_captures'] ?? [])->contains('gateway_payment_id', $gatewayPayment));
            $duplicate = $payment !== null;
        }

        if (! $payment || $this->payments->modeOf($payment) !== $mode || ! is_numeric($entity['amount'] ?? null)) {
            return 'ignored';
        }

        DB::transaction(function () use ($payment, $entity, $gatewayPayment, $duplicate) {
            Payment::whereKey($payment->id)->lockForUpdate()->first();

            if (Refund::where('gateway_refund_id', $entity['id'])->exists()) {
                return;
            }

            $refund = Refund::create([
                'refund_number' => $this->number(), 'request_key' => 'razorpay:'.$entity['id'], 'order_id' => $payment->order_id, 'payment_id' => $payment->id,
                'source' => 'razorpay_dashboard', 'channel' => 'razorpay', 'is_test' => $payment->isTestMode(), 'is_duplicate_payment' => $duplicate,
                'amount_paise' => (int) $entity['amount'], 'status' => Refund::PROCESSING, 'reason' => 'Made in the Razorpay Dashboard',
                'gateway_payment_id' => $gatewayPayment, 'gateway_refund_id' => $entity['id'], 'requested_by_name' => 'Razorpay Dashboard', 'sent_at' => now(),
            ]);
            $this->settle($refund, 'processed', null, 'Razorpay refund '.$entity['id'], 'razorpay');
        }, 3);

        return 'ok';
    }

    private static function matches(Refund $refund, array $entity): bool
    {
        return ($refund->gateway_refund_id !== null && ($entity['id'] ?? null) === $refund->gateway_refund_id)
            || ($entity['receipt'] ?? null) === $refund->refund_number
            || data_get($entity, 'notes.refund_number') === $refund->refund_number;
    }

    private function mode(Refund $refund): string
    {
        return $this->payments->modeOf($refund->payment);
    }

    private function step(Refund $refund, array $from, callable $work, string $otherwise): Refund
    {
        return $this->locked($refund, function (Refund $refund) use ($from, $work, $otherwise) {
            if (! in_array($refund->status, $from, true)) {
                throw new NotAllowed($otherwise);
            }

            $work($refund);
        });
    }

    private function locked(Refund $refund, callable $work): Refund
    {
        return DB::transaction(function () use ($refund, $work) {
            Payment::whereKey($refund->payment_id)->lockForUpdate()->first();
            $current = Refund::whereKey($refund->id)->lockForUpdate()->firstOrFail();
            $work($current);

            return $current->fresh();
        }, 3);
    }

    private function log(Refund $refund, string $event, ?User $by, ?string $note = null, ?string $source = null): void
    {
        RefundEvent::create([
            'refund_id' => $refund->id, 'event' => $event, 'source' => $source ?? ($by ? 'staff' : 'system'),
            'user_id' => $by?->id, 'actor_name' => $by?->name ?? ($source === 'razorpay' ? 'Razorpay' : 'System'), 'note' => $note === null ? null : mb_substr($note, 0, 500),
        ]);
    }

    private function number(): string
    {
        return 'RFD-'.now()->format('Ymd').'-'.strtoupper(Str::random(8));
    }
}
