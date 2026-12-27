<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Orders\RefundService;
use App\Services\Payment\RazorpayPaymentService;
use App\Services\Payment\RazorpayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Razorpay's server-to-server notification of what actually happened to a
 * payment — the source of truth this app relies on independently of
 * whatever the customer's browser reports back via
 * RazorpayPaymentController::verify(). Every write this triggers goes
 * through RazorpayPaymentService, which makes both this and the browser
 * callback safe to fire for the same payment (Razorpay retries webhooks
 * that don't return 2xx, so duplicate deliveries are expected, not an edge
 * case).
 *
 * Registered in routes/api.php (stateless `api` middleware group — no CSRF,
 * no session) rather than routes/web.php, since Razorpay authenticates the
 * request via the X-Razorpay-Signature header, not a browser session.
 *
 * RAZORPAY DASHBOARD SETUP: the webhook (Settings → Webhooks, URL
 * /api/webhooks/razorpay, secret = the mode's Webhook Secret saved in Admin → Settings → Payment Gateway →
 * Razorpay, or RAZORPAY_WEBHOOK_SECRET while nothing is saved there) must be
 * subscribed to `payment.captured`, `payment.failed`, `order.paid`, `refund.processed` and `refund.failed`.
 * Other events are acknowledged and ignored.
 *
 * Only non-PII gateway fields are stored (RazorpayPaymentService::gatewayMeta):
 * the payload also carries the customer's email, phone and UPI VPA, which are
 * never written to payments.meta.
 */
class RazorpayWebhookController extends Controller
{
    public function __construct(
        private readonly RazorpayService $razorpay,
        private readonly RazorpayPaymentService $paymentService,
        private readonly RefundService $refunds,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $rawPayload = $request->getContent();

        // Which mode's webhook secret signed it (Test and Live webhooks have separate secrets).
        $webhookMode = $signature === '' ? null : $this->razorpay->verifyWebhookSignature($rawPayload, $signature);

        if ($webhookMode === null) {
            Log::warning('razorpay.webhook_invalid_signature', ['ip' => $request->ip()]);

            return response()->json(['message' => 'invalid signature'], 400);
        }

        $data = json_decode($rawPayload, true) ?? [];
        $event = $data['event'] ?? null;
        $refundEntity = $data['payload']['refund']['entity'] ?? null;

        if (is_string($event) && str_starts_with($event, 'refund.')) {
            return response()->json(['message' => is_array($refundEntity) ? $this->refunds->fromWebhook($event, $refundEntity, $webhookMode) : 'ignored']);
        }

        $paymentEntity = $data['payload']['payment']['entity'] ?? null;
        $orderEntity = $data['payload']['order']['entity'] ?? null;

        // order.paid carries both the payment and the order entity; fall back to the order entity's id for the
        // Razorpay order reference if the payment entity lacks it.
        if (is_array($paymentEntity) && empty($paymentEntity['order_id']) && is_array($orderEntity) && ! empty($orderEntity['id'])) {
            $paymentEntity['order_id'] = $orderEntity['id'];
        }

        if (! is_array($paymentEntity) || empty($paymentEntity['order_id']) || empty($paymentEntity['id'])) {
            // Not a payment event we care about —
            // acknowledge so Razorpay doesn't keep retrying it.
            return response()->json(['message' => 'ignored']);
        }

        $payment = Payment::where('gateway_order_id', $paymentEntity['order_id'])->first();

        if (! $payment) {
            Log::warning('razorpay.webhook_unknown_gateway_order', ['gateway_order_id' => $paymentEntity['order_id']]);

            return response()->json(['message' => 'order not found']);
        }

        // A Test-mode webhook can never settle a Live payment, and vice versa.
        if ($this->paymentService->modeOf($payment) !== $webhookMode) {
            Log::warning('razorpay.webhook_mode_mismatch', ['payment_id' => $payment->id, 'webhook_mode' => $webhookMode]);

            return response()->json(['message' => 'ignored']);
        }

        $order = $payment->order;

        $meta = RazorpayPaymentService::gatewayMeta($paymentEntity, is_string($event) ? $event : null);

        match ($event) {
            // The amount/currency come from this signed payload (verified above). A missing amount is treated as a
            // mismatch, so a payment is never marked paid without Razorpay confirming exactly what was charged.
            // order.paid is Razorpay's "the order is fully paid" event; it goes through the exact same checks.
            'payment.captured', 'order.paid' => $this->paymentService->markCaptured(
                $order,
                $paymentEntity['id'],
                $paymentEntity['order_id'],
                null,
                is_numeric($paymentEntity['amount'] ?? null) ? (int) $paymentEntity['amount'] : -1,
                (string) ($paymentEntity['currency'] ?? ''),
                $meta,
            ),
            'payment.failed' => $this->paymentService->markFailed(
                $order,
                $paymentEntity['error_description'] ?? 'Payment failed at the gateway.',
                $meta,
            ),
            default => Log::info('razorpay.webhook_unhandled_event', ['event' => $event, 'order_id' => $order->id]),
        };

        return response()->json(['message' => 'ok']);
    }
}
