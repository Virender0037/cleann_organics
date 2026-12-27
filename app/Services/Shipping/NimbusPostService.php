<?php

namespace App\Services\Shipping;

use App\Services\Integrations\IntegrationProblem;
use App\Services\Shipping\Exceptions\NimbusPostAuthenticationFailed;
use App\Services\Shipping\Exceptions\NimbusPostForbidden;
use App\Services\Shipping\Exceptions\NimbusPostMalformedResponse;
use App\Services\Shipping\Exceptions\NimbusPostNotConfigured;
use App\Services\Shipping\Exceptions\NimbusPostRejected;
use App\Services\Shipping\Exceptions\NimbusPostUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The ONLY place that talks to NimbusPost. Every endpoint, header and field below comes from NimbusPost's official
 * Partner API v2 reference (https://api-v2.nimbuspost.com/docs/reference/v2, OpenAPI 2.0.0):
 *
 *   Auth: headers `x-api-key` (npk_…) + `x-api-secret` on EVERY request. No token, no signing.
 *   POST /v2/serviceability    {pickupPincode, deliveryPincode, paymentMode, packages[{weight g, length, width, height}],
 *                               orderValuePaise}                         → data.available[] ([] = not serviceable)
 *   POST /v2/orders            create the order, no booking              → data.order_id
 *   POST /v2/shipments/book    {order_id}                                → data.awb, courier_name, edd, tracking_url…
 *   POST /v2/shipments/pickup  {order_id}                                → data.courier_scheduled…
 *   GET  /v2/tracking/{awb}                                              → data.orderStatus, shipment, latest{…}
 *   POST /v2/shipments/cancel  {awb, reason}                             → NimbusPost order goes back to `created`
 *   GET  /v2/warehouses?limit&cursor                                     → data[] {warehouse_id, name, address},
 *                                                                          meta.pagination.next_cursor (null = last page)
 *
 * Envelopes: success {success: true, data, meta}; failure {success: false, error: {code, detail, status}, meta}.
 * We branch on error.code (documented as stable): 401 UNAUTHORIZED (bad/expired key, IP not allowlisted) and
 * 403 FORBIDDEN (a `viewer` key sent a write) each get their own fixed admin message. Secrets: the key pair goes only into request headers; headers and
 * request bodies (customer PII) are never logged.
 */
class NimbusPostService
{
    public const AUTH_FAILED_MESSAGE = 'NimbusPost authentication failed. Please verify API credentials.';

    public const FORBIDDEN_MESSAGE = 'NimbusPost API key lacks permission for this action (needs the admin role).';

    /** Documented maximum page size for GET /v2/warehouses. */
    private const WAREHOUSE_PAGE_SIZE = 500;

    /** Safety stop for cursor pagination (20 pages × 500 is far beyond any real account). */
    private const MAX_PAGES = 20;

    public function __construct(private NimbusPostConfig $config) {}

    public function isEnabled(): bool
    {
        return $this->config->enabled();
    }

    /** Enabled, with the key pair, the pickup warehouse id and its pincode. */
    public function isConfigured(): bool
    {
        return $this->isEnabled() && $this->missingConfiguration() === [];
    }

    /** Tracking and cancelling an existing shipment need only the key pair, also while new bookings are switched off. */
    public function canReachExisting(): bool
    {
        return $this->missingCredentials() === [];
    }

    /** @return array<int, string> names of the missing settings (never their values) */
    public function missingConfiguration(): array
    {
        $required = [
            'NIMBUSPOST_API_KEY' => $this->config->get('api_key'),
            'NIMBUSPOST_API_SECRET' => $this->config->get('api_secret'),
            'NIMBUSPOST_WAREHOUSE_ID' => $this->config->get('warehouse_id'),
            'NIMBUSPOST_PICKUP_PINCODE' => $this->config->get('pickup_pincode'),
        ];

        $missing = array_keys(array_filter($required, fn ($value) => blank($value)));

        // A base URL left over from the v1 integration would silently send v2 requests to the old host.
        if (! str_contains((string) config('nimbuspost.base_url'), 'api-v2.')) {
            $missing[] = 'NIMBUSPOST_BASE_URL (must be the v2 host https://api-v2.nimbuspost.com)';
        }

        return $missing;
    }

    /**
     * Couriers able to deliver from the pickup pincode to $destinationPincode. NimbusPost's empty `available` list is
     * the "not serviceable" answer; a timeout/5xx throws NimbusPostUnavailable instead (never "not serviceable").
     *
     * @param  array{0: float, 1: float, 2: float}  $dimensionsCm  length, width, height
     * @return array<int, array<string, mixed>>
     */
    public function serviceableCouriers(string $destinationPincode, string $paymentMode, float $orderAmount, int $weightGrams, array $dimensionsCm): array
    {
        $payload = [
            'pickupPincode' => (string) $this->config->get('pickup_pincode'),
            'deliveryPincode' => $destinationPincode,
            'paymentMode' => $paymentMode,
            'packages' => [[
                'weight' => max(1, $weightGrams),          // GRAMS on this endpoint
                'length' => $dimensionsCm[0],
                'width' => $dimensionsCm[1],
                'height' => $dimensionsCm[2],
            ]],
        ];

        if ($paymentMode === 'cod') {
            $payload['orderValuePaise'] = (int) round($orderAmount * 100); // required for COD
        }

        $data = $this->call('POST', '/v2/serviceability', $payload);

        if (! is_array($data) || ! array_key_exists('available', $data) || ! is_array($data['available'])) {
            throw new NimbusPostMalformedResponse('NimbusPost serviceability response had no courier list.');
        }

        return array_values($data['available']);
    }

    /**
     * Step 1 of a booking: create the NimbusPost order (no courier yet).
     *
     * @param  array<string, mixed>  $payload  built by FulfilmentService::orderPayload()
     */
    public function createOrder(array $payload): string
    {
        $data = $this->call('POST', '/v2/orders', $payload);

        if (! is_array($data) || blank($data['order_id'] ?? null)) {
            throw new NimbusPostMalformedResponse('NimbusPost did not return an order id.');
        }

        return (string) $data['order_id'];
    }

    /**
     * Step 2: book a courier for an existing NimbusPost order. Requires the documented awb in the answer; anything
     * else counts as malformed so the caller never stores a half-booking as success.
     *
     * @return array<string, mixed>
     */
    public function book(string $providerOrderId): array
    {
        $data = $this->call('POST', '/v2/shipments/book', ['order_id' => $providerOrderId]);

        if (! is_array($data) || blank($data['awb'] ?? null)) {
            throw new NimbusPostMalformedResponse('NimbusPost did not return an AWB number.');
        }

        return $data;
    }

    /** @return array<string, mixed> pickup result (`courier_scheduled`, `pickup_id`, `pickup_date`, …) */
    public function requestPickup(string $providerOrderId): array
    {
        $data = $this->call('POST', '/v2/shipments/pickup', ['order_id' => $providerOrderId]);

        return is_array($data) ? $data : [];
    }

    /** @return array<string, mixed> tracking summary (`orderStatus`, `shipment`, `latest`) for the AWB */
    public function track(string $awb): array
    {
        $data = $this->call('GET', '/v2/tracking/'.rawurlencode($awb), credentialsOnly: true);

        if (! is_array($data)) {
            throw new NimbusPostMalformedResponse('NimbusPost tracking response had no data.');
        }

        return $data;
    }

    /** @return array<string, mixed> cancel result (`order_id`, `awb`, `order_status`, `refund_amount`) */
    public function cancel(string $awb, string $reason = 'Cancelled by seller'): array
    {
        $data = $this->call('POST', '/v2/shipments/cancel', ['awb' => $awb, 'reason' => $reason], credentialsOnly: true);

        return is_array($data) ? $data : [];
    }

    /**
     * Every warehouse of the org (used by `php artisan nimbuspost:check`). The list is cursor-paginated: each page's
     * `meta.pagination.next_cursor` is sent back as `cursor` with the same `limit` until it is null.
     *
     * @return array<int, array<string, mixed>>
     */
    public function warehouses(): array
    {
        $warehouses = [];
        $cursor = null;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $query = ['limit' => self::WAREHOUSE_PAGE_SIZE] + ($cursor !== null ? ['cursor' => $cursor] : []);
            // Read-only and needs only the key pair: it is how the warehouse id is discovered in the first place.
            $body = $this->call('GET', '/v2/warehouses?'.http_build_query($query), credentialsOnly: true, envelope: true);

            $data = $body['data'] ?? null;
            $warehouses = array_merge($warehouses, is_array($data) ? array_values($data) : []);

            $next = $body['meta']['pagination']['next_cursor'] ?? null;
            if (! is_string($next) || $next === '' || $next === $cursor) {
                break;
            }
            $cursor = $next;
        }

        return $warehouses;
    }

    // ------------------------------------------------------------------ internals

    /** @return mixed the `data` member of a {"success": true, …} envelope (the whole envelope when $envelope) */
    private function call(string $method, string $path, array $payload = [], bool $credentialsOnly = false, bool $envelope = false): mixed
    {
        $this->assertConfigured($credentialsOnly);

        $client = Http::baseUrl((string) config('nimbuspost.base_url'))
            ->withHeaders([
                'x-api-key' => (string) $this->config->get('api_key'),
                'x-api-secret' => (string) $this->config->get('api_secret'),
            ])
            ->acceptJson()
            ->asJson()
            ->timeout(max(1, (int) config('nimbuspost.timeout')));

        $body = $this->decode($this->send($client, $method, $path, $payload), strtok($path, '?'));

        return $envelope ? $body : ($body['data'] ?? null);
    }

    private function send(PendingRequest $client, string $method, string $path, array $payload): Response
    {
        try {
            return $method === 'GET' ? $client->get($path) : $client->post($path, $payload);
        } catch (ConnectionException $e) {
            // Covers timeouts. Only the path is logged — never headers (credentials) or the body (customer PII).
            Log::warning('nimbuspost.unreachable', ['path' => $path, 'error' => class_basename($e)]);

            IntegrationProblem::noAnswer('NimbusPost', 'It did not answer in time.');

            throw new NimbusPostUnavailable('NimbusPost did not respond in time.', previous: $e);
        }
    }

    /** @return array<string, mixed> the whole {"success": true, data, meta} envelope */
    private function decode(Response $response, string $path): array
    {
        $body = $response->json();
        $error = is_array($body) && is_array($body['error'] ?? null) ? $body['error'] : [];
        $code = (string) ($error['code'] ?? '');
        $requestId = is_array($body) ? ($body['meta']['requestId'] ?? null) : null; // safe to log: support correlation id

        if ($response->status() === 401 || $code === 'UNAUTHORIZED') {
            Log::warning('nimbuspost.unauthorized', ['path' => $path, 'request_id' => $requestId]);

            IntegrationProblem::refused('NimbusPost', 'It refused the API key and secret. Check them under Settings → NimbusPost.');

            throw new NimbusPostAuthenticationFailed(self::AUTH_FAILED_MESSAGE);
        }

        if ($response->status() === 403 || $code === 'FORBIDDEN') {
            Log::warning('nimbuspost.forbidden', ['path' => $path, 'request_id' => $requestId]);

            throw new NimbusPostForbidden(self::FORBIDDEN_MESSAGE);
        }

        if ($response->status() === 429 || $code === 'RATE_LIMITED' || $response->serverError()) {
            Log::warning('nimbuspost.unavailable', ['path' => $path, 'http_status' => $response->status(), 'request_id' => $requestId]);

            IntegrationProblem::noAnswer('NimbusPost', 'It is temporarily unavailable or limits the number of requests.');

            throw new NimbusPostUnavailable('NimbusPost is temporarily unavailable. Please try again shortly.');
        }

        if (! is_array($body) || ! array_key_exists('success', $body)) {
            Log::warning('nimbuspost.malformed_response', ['path' => $path, 'http_status' => $response->status()]);

            throw new NimbusPostMalformedResponse('NimbusPost returned an unexpected response.');
        }

        if ($body['success'] !== true) {
            // error.detail is documented as "safe to surface to end users"; it is shown to admins only.
            $detail = trim(strip_tags((string) ($error['detail'] ?? 'Request refused.')));
            Log::info('nimbuspost.rejected', ['path' => $path, 'http_status' => $response->status(), 'code' => $code, 'request_id' => $requestId]);

            throw new NimbusPostRejected(mb_substr($detail, 0, 300));
        }

        return $body;
    }

    /** @return array<int, string> */
    private function missingCredentials(): array
    {
        return array_values(array_filter($this->missingConfiguration(), fn ($name) => ! str_starts_with($name, 'NIMBUSPOST_WAREHOUSE_ID') && ! str_starts_with($name, 'NIMBUSPOST_PICKUP_PINCODE')));
    }

    private function assertConfigured(bool $credentialsOnly = false): void
    {
        if (! $credentialsOnly && ! $this->isEnabled()) {
            throw new NimbusPostNotConfigured('NimbusPost is switched off (Admin → Settings → NimbusPost, or NIMBUSPOST_ENABLED).');
        }

        $missing = $credentialsOnly ? $this->missingCredentials() : $this->missingConfiguration();

        if ($missing !== []) {
            throw new NimbusPostNotConfigured('NimbusPost is not configured. Missing: '.implode(', ', $missing).'.');
        }
    }
}
