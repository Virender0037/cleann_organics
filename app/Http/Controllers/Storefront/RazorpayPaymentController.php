<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Orders\UnpaidOrders;
use App\Services\Payment\RazorpayPaymentService;
use App\Services\Payment\RazorpayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * The page Razorpay-method orders land on after checkout (and can return to
 * to retry). Every action re-checks order ownership the same way
 * OrderController::show does — a customer can never act on another
 * customer's order by guessing its id.
 */
class RazorpayPaymentController extends Controller
{
    public function __construct(
        private readonly RazorpayService $razorpay,
        private readonly RazorpayPaymentService $paymentService,
        private readonly UnpaidOrders $unpaid,
    ) {}

    public function show(Order $order): View|RedirectResponse
    {
        $this->authorizeOrder($order);

        if ($order->payment_method !== 'razorpay') {
            abort(404);
        }

        $order->load('payment');

        // A cancelled order is never offered for payment. Money that still arrives for it is refunded (RefundService).
        if ($order->payment?->status === 'paid' || $order->order_status === 'cancelled') {
            return redirect()->route('orders.show', $order);
        }

        // Before offering the Pay button again, ask Razorpay whether this order was in fact already paid — e.g. the
        // customer paid in their UPI app on mobile and the tab reloaded before Checkout.js reported back. Razorpay's
        // own amount/currency decide it (same checks as the webhook); if Razorpay can't be reached, nothing is marked
        // paid and the page renders as usual. At most once per order every 30 s, so reloading the page can't turn
        // into a stream of blocking Razorpay API calls (the webhook still settles anything in between).
        if (Cache::add('razorpay.reconcile.order.'.$order->id, true, 30) && $this->paymentService->reconcile($order)) {
            return redirect()->route('orders.show', $order)->with('success', 'Payment successful! Order #'.$order->order_number);
        }

        // The time to pay is over. The scheduler does the same; doing it here too means the customer sees the real state
        // at once and can never pay for items that are about to be released.
        if ($order->isPaymentOverdue()) {
            if (Cache::add('razorpay.expire.order.'.$order->id, true, 30)) {
                $this->unpaid->settle($order);
            }

            return $order->fresh()->isPaymentOverdue()
                ? redirect()->route('orders.show', $order)
                : redirect()->route('orders.show', $order)->with(...($order->fresh()->payment_status === 'paid' ? ['success', 'Payment successful! Order #'.$order->order_number] : ['error', 'The time to pay for this order is over.']));
        }

        $gatewayError = null;
        $payment = $order->payment;

        // New payment attempts need Razorpay switched on (Admin → Settings → Payment Gateway) and, for a payment
        // already started, its own mode's credentials. The reconcile above has already run either way.
        // On the live site a Test Mode payment can only be started by an authorised tester. Everyone else waits here
        // until Live Mode is on; ensureGatewayOrder() then replaces the unpaid test order with a live one.
        $mode = $this->paymentService->modeForNextAttempt($payment);

        if (! $this->razorpay->isOfferedTo(Auth::user(), $mode) || ($mode !== null && ! $this->razorpay->canProcess($mode))) {
            $gatewayError = 'Online payment is not available right now. If you have already paid, it will show here shortly; otherwise please contact us to complete this order.';
        } else {
            try {
                $payment = $this->paymentService->ensureGatewayOrder($order);
                $mode = $this->paymentService->modeOf($payment);
            } catch (\Throwable $e) {
                if ($order->fresh()->order_status === 'cancelled') {
                    return redirect()->route('orders.show', $order);
                }

                $gatewayError = 'We could not start the payment right now. Please try again in a moment, or choose Cash on Delivery instead.';
            }
        }

        $user = Auth::user();

        return view('orders.pay', [
            'order' => $order,
            'payment' => $payment,
            'gatewayError' => $gatewayError,
            'razorpayKeyId' => $this->razorpay->keyId($mode),
            'amountInPaise' => $this->paymentService->expectedAmountInPaise($payment),
            'customerName' => $user->name,
            'customerEmail' => $user->email,
            'customerPhone' => $order->shipping_phone,
            'secondsLeft' => $order->payment_expires_at ? max(0, (int) now()->diffInSeconds($order->payment_expires_at, false)) : null,
        ]);
    }

    public function verify(Request $request, Order $order): RedirectResponse
    {
        $this->authorizeOrder($order);

        $validated = $request->validate([
            'razorpay_payment_id' => ['required', 'string'],
            'razorpay_order_id' => ['required', 'string'],
            'razorpay_signature' => ['required', 'string'],
        ]);

        $order->loadMissing('payment');

        if (! $order->payment) {
            abort(404);
        }

        // Same payment id (a repeated callback) on a paid order: nothing to do. A DIFFERENT payment id on a paid
        // order means the customer may have paid twice, so it goes through the full check below and, if Razorpay
        // confirms the capture, is recorded for a refund review (the paid record itself is never changed).
        // A paid record without a Razorpay id (marked paid another way) counts as different, so a real capture is
        // still recorded for review rather than ignored.
        $isRepeatOfPaid = $order->payment->status === 'paid'
            && $order->payment->gateway_payment_id === $validated['razorpay_payment_id'];

        if ($isRepeatOfPaid) {
            return redirect()->route('orders.show', $order)->with('success', 'Payment already confirmed for this order.');
        }

        if ($order->payment->gateway_order_id !== $validated['razorpay_order_id']) {
            Log::warning('razorpay.verify_order_id_mismatch', ['order_id' => $order->id]);

            return redirect()->route('orders.pay', $order)->with('error', 'This payment could not be verified. Please try again.');
        }

        // Checked with the credentials of the mode the payment was created in (it may have changed since).
        $mode = $this->paymentService->modeOf($order->payment);

        $signatureValid = $this->razorpay->verifyPaymentSignature(
            $validated['razorpay_order_id'],
            $validated['razorpay_payment_id'],
            $validated['razorpay_signature'],
            $mode,
        );

        if (! $signatureValid) {
            Log::warning('razorpay.verify_signature_invalid', ['order_id' => $order->id]);

            $this->paymentService->markFailed($order, 'Signature verification failed.');

            return redirect()->route('orders.pay', $order)->with('error', 'We could not verify this payment. Please try again or choose another payment method.');
        }

        // The signature proves order_id|payment_id only — not the amount. Read the amount from Razorpay itself.
        try {
            $gatewayPayment = $this->razorpay->fetchPayment($validated['razorpay_payment_id'], $mode);
        } catch (\Throwable $e) {
            // Nothing is marked paid without a confirmed amount; the payment.captured / order.paid webhook settles it.
            return $this->confirming($order);
        }

        $sameOrder = ($gatewayPayment['order_id'] ?? null) === $validated['razorpay_order_id'];
        $status = $gatewayPayment['status'] ?? null;

        if ($sameOrder && $status === 'authorized') {
            // Authorized is not captured: the money isn't settled to us yet. Orders are created with
            // payment_capture=1, so Razorpay captures it automatically; the webhook (or the reconcile on the next
            // visit to the pay page) marks it paid. Never mark paid here.
            return $this->paymentService->reconcile($order)
                ? redirect()->route('orders.show', $order)->with('success', 'Payment successful! Order #'.$order->order_number)
                : $this->confirming($order);
        }

        if (! $sameOrder || $status !== 'captured') {
            Log::warning('razorpay.verify_gateway_state_unexpected', [
                'order_id' => $order->id,
                'gateway_status' => $gatewayPayment['status'] ?? null,
                'gateway_order_matches' => $sameOrder,
            ]);

            return redirect()->route('orders.pay', $order)->with('error', 'We could not confirm this payment yet. If money was deducted, please contact support instead of paying again.');
        }

        $result = $this->paymentService->markCaptured(
            $order,
            $validated['razorpay_payment_id'],
            $validated['razorpay_order_id'],
            $validated['razorpay_signature'],
            is_numeric($gatewayPayment['amount'] ?? null) ? (int) $gatewayPayment['amount'] : -1,
            (string) ($gatewayPayment['currency'] ?? ''),
            RazorpayPaymentService::gatewayMeta($gatewayPayment, 'checkout_callback'),
        );

        if ($result === RazorpayPaymentService::CAPTURE_DUPLICATE) {
            return redirect()->route('orders.show', $order)->with('success', 'This order was already paid. We received an extra payment from you; our team will review it and refund it to your original payment method.');
        }

        if (! in_array($result, [RazorpayPaymentService::CAPTURE_OK, RazorpayPaymentService::CAPTURE_ALREADY_PAID], true)) {
            return redirect()->route('orders.show', $order)->with('error', 'We could not confirm the amount of this payment. Our team will review it — please contact support and do not pay again.');
        }

        return redirect()->route('orders.show', $order)->with('success', 'Payment successful! Order #'.$order->order_number);
    }

    /** Fired by the browser when the customer closes the Razorpay modal without paying. */
    public function cancel(Order $order): JsonResponse
    {
        $this->authorizeOrder($order);

        $this->paymentService->markCancelled($order);

        return response()->json(['message' => 'ok']);
    }

    /** Razorpay hasn't confirmed a capture yet: tell the customer we're on it, and not to pay again. */
    private function confirming(Order $order): RedirectResponse
    {
        return redirect()->route('orders.show', $order)->with('success', 'Thank you! We are confirming your payment with Razorpay — this page will show it as paid within a few minutes. Please do not pay again.');
    }

    private function authorizeOrder(Order $order): void
    {
        if ($order->user_id !== Auth::id()) {
            abort(404);
        }
    }
}
