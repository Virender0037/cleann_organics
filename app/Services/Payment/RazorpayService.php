<?php

namespace App\Services\Payment;

use App\Models\User;
use App\Services\Integrations\IntegrationProblem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Thin REST client for Razorpay's Orders/Payments API plus the two HMAC
 * checks Razorpay's docs specify (checkout payment signature, webhook
 * signature). Deliberately not the razorpay/razorpay composer package —
 * both operations this app needs are a handful of lines against a plain
 * JSON API, so a hand-rolled client avoids an extra dependency for what
 * Laravel's own Http client and hash_hmac() already do.
 */
class RazorpayService
{
    private const BASE_URL = 'https://api.razorpay.com/v1';

    public function __construct(private readonly RazorpayConfig $config) {}

    /**
     * Whether customers may start a new Razorpay payment: enabled (Admin → Settings → Payment Gateway, or the
     * .env fallback) and the current mode's credentials are usable. Existing payments are handled with
     * canProcess($payment->gateway_mode) instead, so they keep working while new payments are switched off.
     */
    public function isConfigured(): bool
    {
        return $this->config->isEnabled();
    }

    /** Whether this shopper may start a Razorpay payment in $mode (default: current) — see RazorpayConfig::isOfferedTo(). */
    public function isOfferedTo(?User $user, ?string $mode = null): bool
    {
        return $this->config->isOfferedTo($user, $mode);
    }

    /** Whether payments created in $mode can still be verified/reconciled (credentials for that mode exist). */
    public function canProcess(?string $mode = null): bool
    {
        return $this->config->credentials($mode)->canTransact();
    }

    public function mode(): string
    {
        return $this->config->mode();
    }

    /** The public Key ID for a mode (default: current) — safe to render into the checkout page's JS. */
    public function keyId(?string $mode = null): string
    {
        return $this->config->credentials($mode)->keyId;
    }

    /**
     * Creates a Razorpay Order (their "order", not ours) for the given
     * amount. `payment_capture: 1` means Razorpay auto-captures on a
     * successful authorization rather than leaving it in an "authorized"
     * limbo state we'd have to separately capture. The order_number also goes
     * into the order's `notes` so it shows up in the Razorpay Dashboard.
     *
     * @return array{id: string, amount: int, currency: string}
     *
     * @throws RuntimeException when Razorpay isn't configured or the API call fails
     */
    public function createOrder(string $receipt, int $amountInPaise, string $currency = 'INR'): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Razorpay is not configured.');
        }

        $credentials = $this->config->credentials();

        try {
            $response = Http::withBasicAuth($credentials->keyId, $credentials->keySecret)
                ->asJson()
                ->timeout(15)
                ->post(self::BASE_URL.'/orders', [
                    'amount' => $amountInPaise,
                    'currency' => $currency,
                    'receipt' => $receipt,
                    'payment_capture' => 1,
                    'notes' => ['order_number' => $receipt],
                ])
                ->throw();
        } catch (\Throwable $e) {
            Log::error('razorpay.create_order_failed', [
                'receipt' => $receipt,
                'amount' => $amountInPaise,
                'mode' => $credentials->mode,
                'error' => $e->getMessage(),
            ]);

            // Customers cannot pay online while this happens.
            str_contains(strtolower($e->getMessage()), 'authentication')
                ? IntegrationProblem::refused('Razorpay', 'It refused the API key and secret, so customers cannot pay online. Check them under Settings → Razorpay.')
                : IntegrationProblem::noAnswer('Razorpay', 'New online payments could not be started.');

            throw new RuntimeException('Could not create Razorpay order.', previous: $e);
        }

        // Which credentials this gateway order belongs to: stored on the Payment (gateway_mode / gateway_key_id).
        return (array) $response->json() + ['_mode' => $credentials->mode, '_key_id' => $credentials->keyId];
    }

    /**
     * Razorpay's own record of a payment (amount in paise, currency, status, order_id), read server-to-server.
     * The browser callback only proves "order_id|payment_id" via its signature — never how much was paid — so the
     * amount we compare against our order always comes from here (or from the signed webhook payload).
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException when Razorpay isn't configured or the API call fails
     */
    public function fetchPayment(string $paymentId, ?string $mode = null): array
    {
        $credentials = $this->config->credentials($mode);

        if (! $credentials->canTransact()) {
            throw new RuntimeException('Razorpay is not configured.');
        }

        try {
            $response = Http::withBasicAuth($credentials->keyId, $credentials->keySecret)
                ->acceptJson()
                ->timeout(15)
                ->get(self::BASE_URL.'/payments/'.rawurlencode($paymentId))
                ->throw();
        } catch (\Throwable $e) {
            Log::error('razorpay.fetch_payment_failed', ['gateway_payment_id' => $paymentId, 'error' => $e->getMessage()]);

            throw new RuntimeException('Could not fetch Razorpay payment.', previous: $e);
        }

        return (array) $response->json();
    }

    /**
     * Every payment attempt Razorpay has recorded against one of its orders (GET /v1/orders/{id}/payments), read
     * server-to-server. Used to reconcile a pending order before showing the Pay button again — e.g. a customer
     * paid in their UPI app on mobile, and the browser tab reloaded before the Checkout.js success handler ran.
     *
     * @return list<array<string, mixed>>
     *
     * @throws RuntimeException when Razorpay isn't configured or the API call fails
     */
    public function fetchOrderPayments(string $gatewayOrderId, ?string $mode = null): array
    {
        $credentials = $this->config->credentials($mode);

        if (! $credentials->canTransact()) {
            throw new RuntimeException('Razorpay is not configured.');
        }

        try {
            $response = Http::withBasicAuth($credentials->keyId, $credentials->keySecret)
                ->acceptJson()
                ->timeout(10)
                ->get(self::BASE_URL.'/orders/'.rawurlencode($gatewayOrderId).'/payments')
                ->throw();
        } catch (\Throwable $e) {
            Log::warning('razorpay.fetch_order_payments_failed', ['gateway_order_id' => $gatewayOrderId, 'error' => $e->getMessage()]);

            throw new RuntimeException('Could not fetch Razorpay order payments.', previous: $e);
        }

        $items = $response->json('items');

        // "No payments" must be said, not guessed: stock is released on the strength of this answer.
        if (! is_array($items)) {
            throw new RuntimeException('Razorpay gave no usable list of payments.');
        }

        return array_values(array_filter($items, 'is_array'));
    }

    /**
     * Asks Razorpay to refund (part of) a payment: POST /v1/payments/{id}/refund. $receipt is our refund number; it is
     * how the refund is found again if the answer is lost. Two different failures, on purpose: RefundRefused means
     * nothing was refunded, RefundOutcomeUnknown means nobody knows and refundsOf() must be asked before anything else.
     *
     * @return array<string, mixed> Razorpay's refund
     */
    public function refund(string $paymentId, int $amountInPaise, string $receipt, string $mode): array
    {
        $credentials = $this->config->credentials($mode);

        if (! $credentials->canTransact()) {
            throw new RefundRefused('Razorpay credentials for this payment are missing. Nothing was sent.');
        }

        try {
            // Razorpay answers a repeat of the same key with the same refund. A second line of defence only: an unclear
            // answer is still checked (RefundService::check), never sent again.
            $response = Http::withBasicAuth($credentials->keyId, $credentials->keySecret)->asJson()->acceptJson()->timeout(20)
                ->withHeaders(['X-Refund-Idempotency' => $receipt])
                ->post(self::BASE_URL.'/payments/'.rawurlencode($paymentId).'/refund', [
                    'amount' => $amountInPaise,
                    'speed' => 'normal',
                    'receipt' => $receipt,
                    'notes' => ['refund_number' => $receipt],
                ]);
        } catch (\Throwable $e) {
            Log::error('razorpay.refund_no_answer', ['receipt' => $receipt, 'exception' => $e::class]);

            throw new RefundOutcomeUnknown('Razorpay did not answer.', previous: $e);
        }

        $body = $response->json();

        if ($response->successful() && is_array($body) && ! empty($body['id'])) {
            return $body;
        }

        Log::warning('razorpay.refund_not_accepted', ['receipt' => $receipt, 'http_status' => $response->status(), 'code' => data_get($body, 'error.code')]);

        // 400/401/403/404 with Razorpay's own error: a clear no. Anything else (429, 5xx, an unreadable 200) proves nothing.
        if (in_array($response->status(), [400, 401, 403, 404], true) && is_string(data_get($body, 'error.code'))) {
            throw new RefundRefused(mb_substr(trim(strip_tags((string) (data_get($body, 'error.description') ?: 'Razorpay refused the refund.'))), 0, 300));
        }

        throw new RefundOutcomeUnknown('Razorpay gave no usable answer.');
    }

    /**
     * Every refund Razorpay has recorded for a payment (GET /v1/payments/{id}/refunds). Read-only.
     *
     * @return list<array<string, mixed>>
     *
     * @throws RuntimeException when the list could not be read completely
     */
    public function refundsOf(string $paymentId, string $mode): array
    {
        $credentials = $this->config->credentials($mode);

        if (! $credentials->canTransact()) {
            throw new RuntimeException('Razorpay credentials for this payment are missing.');
        }

        try {
            $response = Http::withBasicAuth($credentials->keyId, $credentials->keySecret)->acceptJson()->timeout(15)
                ->get(self::BASE_URL.'/payments/'.rawurlencode($paymentId).'/refunds', ['count' => 100])->throw();
        } catch (\Throwable $e) {
            Log::warning('razorpay.fetch_refunds_failed', ['exception' => $e::class]);

            throw new RuntimeException('Razorpay could not be asked right now.', previous: $e);
        }

        $items = $response->json('items');

        if (! is_array($items)) {
            throw new RuntimeException('Razorpay gave no usable list of refunds.');
        }

        return array_values(array_filter($items, 'is_array'));
    }

    /** Whether a webhook secret is set for a mode (never exposes the value) — for the admin status panel. */
    public function hasWebhookSecret(?string $mode = null): bool
    {
        return $this->config->credentials($mode)->webhookSecret !== '';
    }

    /**
     * The signature Razorpay Checkout hands back to the browser after a
     * successful payment: HMAC-SHA256 of "order_id|payment_id", keyed with
     * the account's Key Secret. Verifying this server-side is what proves
     * the payment actually happened rather than trusting the client's
     * "success" callback alone. Checked against the payment's own mode, with
     * the current key secret and the one it replaced (a key rotated while
     * the customer was paying).
     */
    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature, ?string $mode = null): bool
    {
        foreach ($this->config->credentials($mode)->signingSecrets() as $secret) {
            if (hash_equals(hash_hmac('sha256', $orderId.'|'.$paymentId, $secret), $signature)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Webhook payloads are signed separately from the checkout signature
     * above, with their own secret (set once, when the webhook is created
     * in the Razorpay Dashboard) over the raw request body. Test and Live
     * webhooks have separate secrets.
     *
     * @return string|null The mode whose webhook secret signed it, or null if none did.
     */
    public function verifyWebhookSignature(string $rawPayload, string $signature): ?string
    {
        foreach ($this->config->webhookSecrets() as $mode => $secret) {
            if (hash_equals(hash_hmac('sha256', $rawPayload, $secret), $signature)) {
                return $mode;
            }
        }

        return null;
    }

    /**
     * Checks a mode's saved credentials with a read-only request (GET /v1/payments?count=1): nothing is created
     * or charged. Returns [ok, message]; the message never contains a credential.
     *
     * @return array{0: bool, 1: string}
     */
    public function testConnection(string $mode): array
    {
        $credentials = $this->config->credentials($mode);

        if ($credentials->keyId === '' || $credentials->keySecret === '') {
            return [false, 'The '.ucfirst($mode).' Key ID and Key Secret must be saved first.'];
        }

        if (! RazorpayCredentials::keyMatchesMode($credentials->keyId, $mode)) {
            return [false, 'The saved '.ucfirst($mode).' Key ID is not a '.$mode.' key.'];
        }

        try {
            $response = Http::withBasicAuth($credentials->keyId, $credentials->keySecret)
                ->acceptJson()
                ->timeout(10)
                ->get(self::BASE_URL.'/payments', ['count' => 1]);
        } catch (\Throwable $e) {
            Log::warning('razorpay.connection_test_unreachable', ['mode' => $mode]);

            return [false, 'Razorpay could not be reached. Please try again in a moment.'];
        }

        if ($response->successful()) {
            return [true, 'Connected: Razorpay accepted the '.ucfirst($mode).' credentials.'];
        }

        if (in_array($response->status(), [401, 403], true)) {
            return [false, 'Razorpay rejected the '.ucfirst($mode).' Key ID / Key Secret (authentication failed).'];
        }

        return [false, 'Razorpay returned an error (HTTP '.$response->status().'). Please try again later.'];
    }
}
