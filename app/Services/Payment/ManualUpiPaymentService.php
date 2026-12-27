<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAudit;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Orders\NotAllowed;
use App\Services\Orders\RefundService;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * LEGACY for Manual UPI: new orders can no longer choose `manual_upi` (UPI is
 * paid through Razorpay Checkout). The proof upload/QR parts below only serve
 * existing manual_upi orders. verify()/reject() are NOT legacy — they are the
 * admin verification path for both `manual_upi` and `bank_transfer`
 * (SalesPaymentController::ADMIN_VERIFIED_METHODS), so keep them.
 *
 * All state transitions for a Manual UPI Payment go through here, mirroring
 * RazorpayPaymentService's idempotency rules: once a payment is 'paid',
 * nothing here downgrades or overwrites it again, and every write is
 * guarded inside a locked transaction.
 *
 * Proof screenshots are stored on the private 'local' disk (never 'public')
 * under a server-generated filename — the customer's original filename and
 * extension are never trusted or persisted.
 */
class ManualUpiPaymentService
{
    private const CASH_ALREADY_RECORDED = 'The cash for this order has already been recorded.';

    private const PROOF_DISK = 'local';

    private const PROOF_DIRECTORY = 'manual-upi-proofs';

    /** Only these detected (server-side, not client-supplied) MIME types are ever accepted or stored. */
    private const ALLOWED_MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * @return array{available: bool, upiId: ?string, payeeName: string, amount: float, qrSvg: ?string}
     */
    public function buildPaymentDetails(Order $order): array
    {
        $upiId = trim((string) (Setting::cached('payment')['upi_id'] ?? ''));
        $payeeName = (string) config('app.name');

        if ($upiId === '') {
            return [
                'available' => false,
                'upiId' => null,
                'payeeName' => $payeeName,
                'amount' => (float) $order->grand_total,
                'qrSvg' => null,
            ];
        }

        $amount = (float) $order->grand_total;

        $upiUri = 'upi://pay?'.http_build_query([
            'pa' => $upiId,
            'pn' => $payeeName,
            'am' => number_format($amount, 2, '.', ''),
            'cu' => 'INR',
            'tn' => 'Order '.$order->order_number,
        ], '', '&', PHP_QUERY_RFC3986);

        $qrSvg = (new Builder(
            writer: new SvgWriter,
            data: $upiUri,
            size: 260,
            margin: 10,
        ))->build()->getString();

        return [
            'available' => true,
            'upiId' => $upiId,
            'payeeName' => $payeeName,
            'amount' => $amount,
            'qrSvg' => $qrSvg,
        ];
    }

    /**
     * Records (or re-records, on resubmission after a rejection) the
     * customer's proof of payment. Never touches an already-'paid' payment.
     * A newly uploaded screenshot replaces and deletes the previous one, if
     * any, so a resubmission never leaves an orphaned file behind; if no new
     * screenshot is given, whatever proof file already exists is left alone.
     */
    public function submitProof(Order $order, string $upiReference, ?UploadedFile $screenshot): void
    {
        DB::transaction(function () use ($order, $upiReference, $screenshot) {
            /** @var Payment $payment */
            $payment = $order->payment()->lockForUpdate()->firstOrFail();

            if ($payment->status === 'paid') {
                return;
            }

            $update = [
                'upi_reference' => $upiReference,
                'submitted_at' => now(),
                'status' => 'pending',
                'rejected_at' => null,
            ];

            if ($screenshot) {
                $oldPath = $payment->proof_path;

                $update['proof_path'] = $this->storeProof($screenshot);

                if ($oldPath) {
                    Storage::disk(self::PROOF_DISK)->delete($oldPath);
                }
            }

            $payment->update($update);
        });

        Log::info('manual_upi.proof_submitted', ['order_id' => $order->id]);
    }

    /**
     * Admin action — never called automatically. Marking paid also confirms
     * the order, same as a captured Razorpay payment.
     */
    public function verify(Payment $payment, ?string $adminNote, ?User $admin = null, ?string $reference = null, bool $separateTransfer = false): void
    {
        try {
            $this->credit($payment, $adminNote, $admin, $reference, $separateTransfer);
        } catch (UniqueConstraintViolationException) {
            // Two people credited the same reference to different orders at the same moment: one of them won.
            throw new NotAllowed('This bank reference has just been used for another order. Check the bank statement again.');
        }

        Log::info('manual_upi.payment_verified', ['payment_id' => $payment->id]);
    }

    /** A bank reference as it is compared: "utr: hdfc-0012 34" and "UTRHDFC001234" are the same transfer. */
    public static function referenceKey(string $reference): string
    {
        return substr((string) preg_replace('/[^A-Z0-9]/', '', strtoupper($reference)), 0, 100);
    }

    /** The payment this reference was already credited to, if any. References are compared per payment method only. */
    public function creditedElsewhere(Payment $payment, string $reference): ?Payment
    {
        $key = $payment->payment_method.':'.self::referenceKey($reference);

        return Payment::with('order:id,order_number')->whereKeyNot($payment->id)->where('status', 'paid')
            ->where(fn ($query) => $query->where('credited_reference', $key)
                ->orWhere('credited_reference', 'like', $key.'#%')
                // Verified before references were kept separately.
                ->orWhere(fn ($query) => $query->whereNull('credited_reference')->where('payment_method', $payment->payment_method)->where('transaction_id', trim($reference))))
            ->first();
    }

    private function credit(Payment $payment, ?string $adminNote, ?User $admin, ?string $reference, bool $separateTransfer): void
    {
        DB::transaction(function () use ($payment, $adminNote, $admin, $reference, $separateTransfer) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status === 'paid') {
                return;
            }

            $reference = trim((string) $reference) ?: $payment->upi_reference;
            $key = filled($reference) ? self::referenceKey($reference) : '';
            $other = $key !== '' ? $this->creditedElsewhere($payment, $reference) : null;

            if ($other && ! $separateTransfer) {
                throw new NotAllowed("The reference {$reference} was already credited to order ".($other->order?->order_number ?? '#'.$other->order_id).'. Nothing was changed.');
            }

            $payment->forceFill([
                'status' => 'paid',
                'transaction_id' => $reference,
                'paid_at' => now(),
                'admin_note' => $adminNote,
                'credited_reference' => $key === '' ? null : $payment->payment_method.':'.$key.($other ? '#'.$payment->id : ''),
            ])->save();
            PaymentAudit::record($payment, PaymentAudit::VERIFIED, $admin, $adminNote, array_filter([
                'reference' => $reference,
                'same_reference_as_order' => $other?->order?->order_number,
            ]));

            $order = $payment->order()->lockForUpdate()->first();
            $order->forceFill(['payment_status' => 'paid'])->save();

            if ($order->order_status === 'cancelled') {
                app(RefundService::class)->requestForLatePayment($payment);
            }

            if ($order->order_status === 'pending') {
                $order->forceFill([
                    'order_status' => 'confirmed',
                    'confirmed_at' => now(),
                ])->save();
            }
        });
    }

    /**
     * Admin action: the cash of a DELIVERED Cash on Delivery order has been received. Without this a COD order stays
     * "pending" for ever and never counts as revenue. Returns null on success, otherwise why nothing was changed.
     */
    public function recordCashReceived(Payment $payment, string $amountReceived, ?string $adminNote, ?User $admin): ?string
    {
        try {
            $refused = DB::transaction(function () use ($payment, $amountReceived, $adminNote, $admin) {
                $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
                $order = $payment->order()->lockForUpdate()->first();

                if ($refused = $this->cashRefusedReason($payment, $order, $amountReceived)) {
                    return $refused;
                }

                $payment->update(['status' => 'paid', 'paid_at' => now(), 'admin_note' => $adminNote]);
                $order->forceFill(['payment_status' => 'paid'])->save();

                PaymentAudit::record($payment, PaymentAudit::CASH_RECEIVED, $admin, $adminNote, [
                    'order_number' => $order->order_number,
                    'order_total' => (string) $order->grand_total,
                    'shipment_status' => $order->latestShipment?->status,
                ], once: true);

                return null;
            });
        } catch (UniqueConstraintViolationException) {
            return self::CASH_ALREADY_RECORDED;
        }

        if ($refused === null) {
            Log::info('cod.cash_recorded', ['payment_id' => $payment->id, 'admin_id' => $admin?->id]);
        }

        return $refused;
    }

    private function cashRefusedReason(Payment $payment, ?Order $order, string $amountReceived): ?string
    {
        $paise = fn ($amount): int => (int) round((float) $amount * 100);

        return match (true) {
            ! $order || $payment->payment_method !== 'cod' || $order->payment_method !== 'cod' => 'Cash can only be recorded for a Cash on Delivery order.',
            $payment->status === 'paid' || $order->payment_status === 'paid' => self::CASH_ALREADY_RECORDED,
            $payment->status !== 'pending' || $order->payment_status !== 'pending' => 'This payment is not waiting for cash.',
            $order->order_status !== 'delivered' => 'Cash can only be recorded once the order is marked Delivered.',
            in_array($order->latestShipment?->status, [Shipment::RTO, Shipment::RTO_IN_TRANSIT, Shipment::RTO_DELIVERED], true) => 'The courier reports that this parcel is coming back to you, so no cash can be recorded. Check the shipment first.',
            $paise($payment->amount) !== $paise($order->grand_total) => 'The payment amount and the order total are different. Nothing was recorded; check the order first.',
            $paise($amountReceived) !== $paise($payment->amount) => 'The amount received must be exactly ₹'.number_format((float) $payment->amount, 2).'. Nothing was recorded.',
            default => null,
        };
    }

    /**
     * Admin action — leaves order.payment_status at 'pending' (not
     * 'failed'): the order isn't dead, the customer can resubmit. The more
     * specific 'rejected' state lives only on the Payment row.
     */
    public function reject(Payment $payment, string $adminNote, ?User $admin = null): void
    {
        DB::transaction(function () use ($payment, $adminNote, $admin) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status === 'paid') {
                return;
            }

            $payment->update([
                'status' => 'rejected',
                'rejected_at' => now(),
                'admin_note' => $adminNote,
            ]);
            PaymentAudit::record($payment, PaymentAudit::REJECTED, $admin, $adminNote);
        });

        Log::info('manual_upi.payment_rejected', ['payment_id' => $payment->id]);
    }

    /**
     * Streams the proof file directly from the private disk — callers are
     * responsible for authorizing the viewer (admin, or the order's owner)
     * before calling this; it never returns a public, shareable URL.
     */
    public function streamProof(Payment $payment): StreamedResponse
    {
        if (! $payment->proof_path || ! Storage::disk(self::PROOF_DISK)->exists($payment->proof_path)) {
            abort(404);
        }

        return Storage::disk(self::PROOF_DISK)->response($payment->proof_path);
    }

    private function storeProof(UploadedFile $file): string
    {
        $extension = self::ALLOWED_MIME_EXTENSIONS[$file->getMimeType()] ?? null;

        if (! $extension) {
            throw new RuntimeException('Unsupported payment proof file type.');
        }

        $filename = Str::uuid()->toString().'.'.$extension;

        return $file->storeAs(self::PROOF_DIRECTORY, $filename, self::PROOF_DISK);
    }
}
