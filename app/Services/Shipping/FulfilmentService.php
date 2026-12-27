<?php

namespace App\Services\Shipping;

use App\Models\Order;
use App\Models\Shipment;
use App\Services\Shipping\Exceptions\NimbusPostException;
use App\Services\Shipping\Exceptions\NimbusPostUnavailable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Business rules around courier bookings. Controllers call this; only NimbusPostService talks to the API.
 *
 * - Payment gate: Order::fulfilmentBlockedReason() (COD once confirmed; everything else once paid/verified).
 * - One live shipment per order: `shipments.active_order_id` is UNIQUE and is claimed BEFORE any API call, so double
 *   clicks / concurrent requests cannot book twice. A timeout keeps the claim (NimbusPost may have acted) until an
 *   admin confirms otherwise and releases it.
 * - Booking uses NimbusPost v2's documented two-step flow — create the order, then book it — and stores the
 *   NimbusPost order id as soon as it exists. A failed booking is retried on the SAME NimbusPost order and the SAME
 *   shipment row, and a booking after a cancelled shipment re-books that shipment's NimbusPost order (back at
 *   `created`), so retries never create duplicate NimbusPost orders or duplicate shipment records.
 * - Shipping never touches payment_status. Customer shipping charges are not affected by courier rates.
 */
class FulfilmentService
{
    public function __construct(private readonly NimbusPostService $nimbus) {}

    /**
     * Everything that stops a booking right now, worded for admins. Empty = can create.
     *
     * @return array<int, string>
     */
    public function blockers(Order $order): array
    {
        $blockers = [];

        if (! $this->nimbus->isConfigured()) {
            $blockers[] = 'NimbusPost is not configured.';
        }

        if ($reason = $order->fulfilmentBlockedReason()) {
            $blockers[] = $reason;
        }

        if (in_array($order->order_status, ['delivered'], true)) {
            $blockers[] = 'This order is already delivered.';
        }

        if ($order->activeShipment()->exists()) {
            $blockers[] = 'This order already has a live shipment.';
        }

        return array_merge($blockers, $this->payloadProblems($order));
    }

    /**
     * Order data NimbusPost v2 would refuse (limits from the documented CreateOrderRequest / ShippingAddress /
     * OrderItem schemas), checked before anything is sent so the admin can fix the order first.
     *
     * @return array<int, string>
     */
    private function payloadProblems(Order $order): array
    {
        $problems = [];
        $orderNumber = (string) $order->order_number;

        if ($orderNumber === '' || mb_strlen($orderNumber) > 50 || ! preg_match('/^[A-Za-z0-9#-]+$/', $orderNumber)) {
            // NimbusPost silently strips other characters, which could collide with another order's number.
            $problems[] = 'The order number must be at most 50 characters of letters, digits, "-" or "#".';
        }

        $line1 = trim((string) $order->shipping_address_line_1);
        if ($line1 === '' || mb_strlen($line1) > 200) {
            $problems[] = 'Delivery address line 1 must be filled in and at most 200 characters.';
        }

        $state = trim((string) $order->shipping_state);
        if ($state === '' || mb_strlen($state) > 50 || preg_match('/\d/', $state)) {
            $problems[] = 'The delivery state must be a state name of at most 50 characters, without digits.';
        }

        if (! preg_match('/^\d{6}$/', (string) $order->shipping_pincode)) {
            $problems[] = 'The delivery pincode must be 6 digits.';
        }

        if (! preg_match('/^[6-9]\d{9}$/', (string) $this->tenDigitPhone($order->shipping_phone))) {
            $problems[] = 'The delivery phone number must be a 10-digit mobile number starting with 6, 7, 8 or 9.';
        }

        $order->loadMissing('items');
        if ($order->items->isEmpty()) {
            $problems[] = 'This order has no items.';
        }
        if ($order->items->contains(fn ($item) => blank($item->variant_sku))) {
            $problems[] = 'Every item needs a SKU (NimbusPost requires one per item).';
        }
        if ($order->items->contains(fn ($item) => mb_strlen((string) $item->variant_sku) > 100)) {
            $problems[] = 'An item SKU is longer than the 100 characters NimbusPost accepts.';
        }

        return $problems;
    }

    /**
     * The earlier attempt whose NimbusPost order the next booking will re-book instead of creating a new one: the
     * latest failed (unbooked) or cancelled shipment that has a NimbusPost order id. A failed booking leaves that
     * order at `created`, and cancelling a shipment returns it to `created`, so it can be booked again — while a
     * second POST /v2/orders with the same order number would be refused (unique per sales channel).
     */
    public function reusableNimbusOrder(Order $order): ?Shipment
    {
        return Shipment::where('order_id', $order->id)
            ->whereIn('status', Shipment::RELEASED)
            ->whereNotNull('provider_order_id')
            ->whereNull('provider_shipment_id') // only the old v1 integration set this: its order ids are not v2's
            ->latest('id')
            ->first();
    }

    /**
     * Prefill for the admin's package form: total weight from the order-item snapshots (kg → g), and dimensions only
     * when every unit is one variant with all three dimensions recorded — multi-item parcels are measured by the
     * packer, never guessed.
     *
     * @return array{weight_grams: ?int, length_cm: ?float, width_cm: ?float, height_cm: ?float, warnings: array<int, string>}
     */
    public function packageSuggestion(Order $order): array
    {
        $order->loadMissing('items.variant');
        $warnings = [];
        $grams = 0;
        $weightKnown = true;

        foreach ($order->items as $item) {
            if ($item->weight === null || (float) $item->weight <= 0) {
                $weightKnown = false;
                $warnings[] = "No weight recorded for \"{$item->product_name}\".";
            } else {
                $grams += (int) round((float) $item->weight * 1000) * (int) $item->quantity; // variant weight is kg
            }
        }

        $dimensions = ['length_cm' => null, 'width_cm' => null, 'height_cm' => null];
        $single = $order->items->count() === 1 && (int) $order->items->first()->quantity === 1 ? $order->items->first()->variant : null;

        if ($single && $single->length_cm && $single->width_cm && $single->height_cm) {
            $dimensions = ['length_cm' => (float) $single->length_cm, 'width_cm' => (float) $single->width_cm, 'height_cm' => (float) $single->height_cm];
        } else {
            $missing = $order->items->filter(fn ($item) => ! $item->variant || ! $item->variant->length_cm || ! $item->variant->width_cm || ! $item->variant->height_cm);
            if ($missing->isNotEmpty()) {
                $warnings[] = 'Package dimensions are incomplete for: '.$missing->pluck('product_name')->unique()->implode(', ').'. Measure the packed parcel.';
            } else {
                $warnings[] = 'Several items: measure the packed parcel.';
            }
        }

        return ['weight_grams' => $weightKnown ? $grams : null] + $dimensions + ['warnings' => $warnings];
    }

    /**
     * Books the order with NimbusPost. Returns the Shipment (booked, failed or unconfirmed); throws only when the
     * booking may not be attempted (gate/duplicate), with an admin-safe message.
     *
     * @param  array{weight_grams: int, length_cm: float, width_cm: float, height_cm: float}  $package
     */
    public function createShipment(Order $order, array $package): Shipment
    {
        if ($blockers = $this->blockers($order)) {
            throw new FulfilmentNotAllowed(implode(' ', $blockers));
        }

        $order->loadMissing('items');
        $isCod = $order->payment_method === 'cod';
        $attributes = [
            'order_id' => $order->id,
            'provider' => Shipment::PROVIDER_NIMBUSPOST,
            'active_order_id' => $order->id, // claims the one-live-shipment slot (UNIQUE)
            'status' => Shipment::CREATING,
            'payment_type' => $isCod ? 'cod' : 'prepaid',
            'cod_amount' => $isCod ? $order->grand_total : 0,
            'package_weight_grams' => $package['weight_grams'],
            'package_length_cm' => $package['length_cm'],
            'package_width_cm' => $package['width_cm'],
            'package_height_cm' => $package['height_cm'],
            'failure_reason' => null,
        ];

        // A retry reuses the latest failed attempt instead of adding a new row. Independently, an existing NimbusPost
        // order (from a failed booking, or one whose shipment was cancelled) is re-booked rather than re-created.
        // NimbusPost v2 has no endpoint to change that order's parcel, so a re-booking always ships the ORIGINAL
        // package. A different parcel is refused instead of silently swapped — booking a repacked parcel under the
        // old weight risks courier weight-discrepancy charges (the admin page prefills and explains the original).
        $retry = Shipment::where('order_id', $order->id)->where('status', Shipment::FAILED)->whereNull('awb_number')->latest('id')->first();
        $existing = $this->reusableNimbusOrder($order);

        if ($existing) {
            $original = $existing->only(['package_weight_grams', 'package_length_cm', 'package_width_cm', 'package_height_cm']);

            if (! in_array(null, $original, true) && ! $this->samePackage($original, $package)) {
                throw new FulfilmentNotAllowed(sprintf(
                    'This order already exists at NimbusPost with a %d g, %s × %s × %s cm parcel, and NimbusPost cannot change a parcel after the order is created. '
                    .'Re-book it with those exact details, or create the order manually in the NimbusPost panel if the parcel has changed.',
                    $original['package_weight_grams'], $original['package_length_cm'] + 0, $original['package_width_cm'] + 0, $original['package_height_cm'] + 0,
                ));
            }

            $attributes['provider_order_id'] = $existing->provider_order_id;
        }

        try {
            // The order row is locked while the slot is claimed: a cancellation either finished before (then we refuse) or
            // sees this shipment and waits for it.
            $shipment = DB::transaction(function () use ($order, $retry, $attributes) {
                $current = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

                if ($reason = $current->fulfilmentBlockedReason()) {
                    throw new FulfilmentNotAllowed($reason);
                }

                return $retry ? tap($retry)->update($attributes) : Shipment::create($attributes);
            });
        } catch (UniqueConstraintViolationException) {
            throw new FulfilmentNotAllowed('A shipment for this order is already being created or exists.');
        }

        // Step 1 — the NimbusPost order (skipped on a retry whose order already exists there).
        if (blank($shipment->provider_order_id)) {
            try {
                $shipment->update(['provider_order_id' => $this->nimbus->createOrder($this->orderPayload($order, $shipment))]);
            } catch (NimbusPostUnavailable $e) {
                return $this->unconfirmed($shipment, $order, $e);
            } catch (NimbusPostException $e) {
                return $this->failed($shipment, $order, $e);
            }
        }

        // Step 2 — book a courier for it.
        try {
            $booking = $this->nimbus->book($shipment->provider_order_id);
        } catch (NimbusPostUnavailable $e) {
            return $this->unconfirmed($shipment, $order, $e);
        } catch (NimbusPostException $e) {
            return $this->failed($shipment, $order, $e); // e.g. "No serviceable courier" — retry re-books this order
        }

        $shipment->update([
            'status' => Shipment::BOOKED,
            'provider_status' => mb_substr((string) ($booking['order_status'] ?? 'booked'), 0, 40),
            'awb_number' => mb_substr((string) $booking['awb'], 0, 50),
            'courier_name' => isset($booking['courier_name']) ? mb_substr((string) $booking['courier_name'], 0, 100) : null,
            'pickup_id' => filled($booking['pickup_id'] ?? null) ? mb_substr((string) $booking['pickup_id'], 0, 50) : null,
            'label_url' => $this->safeUrl($booking['label_url'] ?? null),
            'tracking_url' => $this->safeUrl($booking['tracking_url'] ?? null),
            'estimated_delivery_at' => $this->date($booking['edd'] ?? null),
            'failure_reason' => null,
            'booked_at' => now(),
        ]);

        // Courier id in its own write, AFTER the booking (AWB, label, tracking) is safely stored: documented ids are 24
        // characters and only fit once migration 2026_10_18_100100 has widened the column to 64. If the code is live
        // before that migration, strict mode would reject it — that must never lose a booking the courier already has.
        // An id that doesn't fit is not stored rather than cut off; courier_name still identifies the courier.
        $courierId = (string) ($booking['courier_id'] ?? '');
        if ($courierId !== '' && mb_strlen($courierId) <= 64) {
            try {
                $shipment->update(['courier_id' => $courierId]);
            } catch (QueryException) {
                Log::warning('shipment.courier_id_not_stored', ['shipment_id' => $shipment->id, 'length' => mb_strlen($courierId)]);
            }
        }

        Log::info('shipment.booked', ['order_id' => $order->id, 'shipment_id' => $shipment->id]);

        if (app(NimbusPostConfig::class)->get('auto_pickup')) {
            $this->schedulePickup($shipment);
        }

        return $shipment->fresh();
    }

    /**
     * After a timeout, an admin checked the NimbusPost panel and confirmed nothing was booked: release the slot so a
     * new attempt is allowed. (If it WAS booked there, they must not use this — cancel it in NimbusPost first.)
     */
    public function releaseUnconfirmed(Shipment $shipment): void
    {
        if ($shipment->status !== Shipment::CREATION_UNCONFIRMED) {
            throw new FulfilmentNotAllowed('Only an unconfirmed creation can be released.');
        }

        $shipment->update(['status' => Shipment::FAILED, 'active_order_id' => null, 'failure_reason' => 'Released by admin after NimbusPost did not confirm the booking.']);
    }

    /**
     * Pulls the latest tracking event. Internal status changes only for the lifecycle statuses v2 documents
     * (Shipment::NIMBUSPOST_ORDER_STATUSES), `created` (the shipment was cancelled in the NimbusPost panel, which
     * returns the order to `created`) or a documented pickup time; everything else is stored raw and shown as
     * NimbusPost's own text. A delivered shipment is recorded on the SHIPMENT only — the order's status is never
     * changed here; admins mark orders delivered.
     */
    public function refreshTracking(Shipment $shipment): Shipment
    {
        if (! $shipment->isTrackable()) {
            throw new FulfilmentNotAllowed('This shipment cannot be tracked.');
        }

        $data = $this->nimbus->track($shipment->awb_number);
        $latest = is_array($data['latest'] ?? null) ? $data['latest'] : null;
        $history = $shipment->tracking_history ?? [];

        if ($latest) {
            $event = [
                'status_code' => mb_substr((string) ($latest['statusCode'] ?? ''), 0, 20),
                'status' => mb_substr((string) ($latest['shipStatus'] ?? ''), 0, 60),
                'location' => mb_substr((string) ($latest['location'] ?? ''), 0, 120),
                'event_time' => mb_substr((string) ($latest['eventTime'] ?? ''), 0, 30),
                'message' => mb_substr((string) ($latest['message'] ?? ''), 0, 200),
            ];
            $last = end($history) ?: null;
            if ($last === false || $last === null || ($last['event_time'] ?? null) !== $event['event_time'] || ($last['status_code'] ?? null) !== $event['status_code']) {
                $history[] = $event;
                $history = array_slice($history, -50);
            }
        }

        $orderStatus = strtolower(trim((string) ($data['orderStatus'] ?? '')));
        $updates = [
            'tracking_history' => $history,
            'provider_status' => mb_substr($latest['statusCode'] ?? ($orderStatus !== '' ? $orderStatus : (string) $shipment->provider_status), 0, 40),
            'estimated_delivery_at' => $this->date($data['shipment']['edd'] ?? null) ?? $shipment->estimated_delivery_at,
            'last_synced_at' => now(),
        ];

        // This shipment has an AWB, so an order back at `created` means its booking was cancelled outside this app —
        // but only trusted when the parcel was never picked up, the shipment is still pre-pickup, and the booking is
        // not brand new (a transient `created` right after booking must never free the slot for a duplicate booking).
        // Otherwise it is only logged for the admin.
        $cancelledInPanel = $orderStatus === 'created'
            && blank($data['shipment']['pickedAt'] ?? null)
            && in_array($shipment->status, [Shipment::BOOKED, Shipment::PENDING_PICKUP], true)
            && $shipment->booked_at !== null && $shipment->booked_at->lte(now()->subMinutes(30));
        $mapped = $orderStatus === 'created'
            ? ($cancelledInPanel ? Shipment::CANCELLED : null)
            : (Shipment::NIMBUSPOST_ORDER_STATUSES[$orderStatus] ?? null);

        if ($mapped !== null) {
            $updates['status'] = $mapped;
            if ($mapped === Shipment::CANCELLED) {
                $updates['active_order_id'] = null;
                $updates['cancelled_at'] = $shipment->cancelled_at ?? now();
            } elseif ($mapped === Shipment::DELIVERED) {
                $updates['delivered_at'] = $shipment->delivered_at ?? $this->date($data['milestones']['deliveredAt'] ?? null) ?? now();
            }
        } elseif ($orderStatus !== '') {
            Log::notice('shipment.unmapped_status', ['shipment_id' => $shipment->id, 'status' => $orderStatus]);
        }

        // A documented pickup time means the courier has the parcel: it is no longer cancellable from here.
        if (filled($data['shipment']['pickedAt'] ?? null) && in_array($updates['status'] ?? $shipment->status, [Shipment::BOOKED, Shipment::PENDING_PICKUP], true)) {
            $updates['status'] = Shipment::IN_TRANSIT;
        }

        $shipment->update($updates);

        return $shipment->fresh();
    }

    public function cancel(Shipment $shipment): Shipment
    {
        if (! $shipment->isCancellable()) {
            throw new FulfilmentNotAllowed('This shipment can no longer be cancelled.');
        }

        $result = $this->nimbus->cancel($shipment->awb_number, 'Cancelled by seller'); // throws on refusal — nothing changes then

        // provider_order_id stays on the row: the NimbusPost order is back at `created`, and the next booking re-books it.
        $shipment->update([
            'status' => Shipment::CANCELLED,
            'provider_status' => mb_substr(filled($result['order_status'] ?? null) ? (string) $result['order_status'] : 'cancelled', 0, 40),
            'active_order_id' => null,
            'cancelled_at' => now(),
        ]);

        return $shipment->fresh();
    }

    /**
     * The create-order body, field-for-field from NimbusPost v2's documented `POST /v2/orders` contract.
     *
     * Money: NimbusPost computes "order total = Σ line totals + org_charges.shipping_charges + cod_charges +
     * other_charges − discount_amount" and refuses a COD collectable above it (COLLECTABLE_EXCEEDS_TOTAL). Our prices
     * are tax-inclusive, so items go at their stored price with NO tax_rate (NimbusPost would add tax on top, rounded
     * up); shipping and the coupon discount go in org_charges, and any positive remainder up to the stored
     * grand_total — GST that older orders added on top — goes in other_charges. The order's tax_amount is sent only as
     * org_charges.tax_amount, which NimbusPost documents as records-only. order_amount = grand_total declares the
     * total outright (it replaces the calculated one and caps the collectable), and COD collects exactly that.
     *
     * @return array<string, mixed>
     */
    public function orderPayload(Order $order, Shipment $shipment): array
    {
        $items = $order->items->map(fn ($item) => [
            'name' => (string) $item->product_name,
            'qty' => (int) $item->quantity,
            'price' => round((float) $item->unit_price, 2),           // unit price in rupees, tax-inclusive
            'sku' => (string) $item->variant_sku,
        ])->values()->all();

        // In paise, from exactly what is sent, so float error can't open a gap against NimbusPost's own sum.
        $itemsPaise = array_sum(array_map(fn ($item) => (int) round($item['price'] * 100) * $item['qty'], $items));
        $grandPaise = (int) round((float) $order->grand_total * 100);
        $shippingPaise = max(0, (int) round((float) $order->shipping_amount * 100));
        $discountPaise = min(max(0, (int) round((float) $order->discount_amount * 100)), $itemsPaise); // DISCOUNT_EXCEEDS_SUBTOTAL
        $otherPaise = 0;

        $remainder = $grandPaise - ($itemsPaise - $discountPaise + $shippingPaise);
        if ($remainder > 0) {
            $otherPaise = $remainder;                                     // legacy GST added on top (or rounding)
        } elseif ($remainder < 0) {
            $discountPaise = min($itemsPaise, $discountPaise - $remainder); // rounding drift the other way
        }

        $orgCharges = array_filter([
            'shipping_charges' => $shippingPaise / 100,
            'discount_amount' => $discountPaise / 100,
            'other_charges' => $otherPaise / 100,
            'tax_amount' => round(max(0, (float) $order->tax_amount), 2),  // records only, never added by NimbusPost
        ], fn ($amount) => $amount > 0);

        $payload = [
            'order_number' => (string) $order->order_number,
            'order_type' => 'b2c',                                    // documented value for a normal forward order
            'payment_mode' => $shipment->payment_type,                // cod | prepaid
            'warehouse_id' => (string) app(NimbusPostConfig::class)->get('warehouse_id'),
            'shipping_address' => array_filter([
                'name' => (string) $order->shipping_name,
                'address' => (string) $order->shipping_address_line_1,
                'address_opt' => filled($order->shipping_address_line_2) ? (string) $order->shipping_address_line_2 : null,
                'pincode' => (int) $order->shipping_pincode,           // number, per the docs
                'city' => (string) $order->shipping_city,
                'state' => (string) $order->shipping_state,
                'country' => filled($order->shipping_country) ? (string) $order->shipping_country : null,
                'phone' => (int) $this->tenDigitPhone($order->shipping_phone), // number, per the docs
            ], fn ($value) => $value !== null && $value !== ''),
            'items' => $items,
            'package' => [
                'weight' => round($shipment->package_weight_grams / 1000, 3), // KILOGRAMS on this endpoint
                'length' => (float) $shipment->package_length_cm,
                'width' => (float) $shipment->package_width_cm,
                'height' => (float) $shipment->package_height_cm,
            ],
        ];

        if ($orgCharges !== []) {
            $payload['org_charges'] = $orgCharges;
        }

        $payload['order_amount'] = $grandPaise / 100;                     // declared total, cod AND prepaid

        if ($shipment->payment_type === 'cod') {
            $payload['order_collectable_amount'] = $grandPaise / 100;     // required for COD; never above order_amount
        }

        if ((int) round(self::documentedOrderTotal($payload) * 100) !== $grandPaise) {
            // Not fatal (order_amount declares the total), but the breakup no longer adds up — worth a look.
            Log::notice('shipment.payload_total_mismatch', ['order_id' => $order->id]);
        }

        return $payload;
    }

    /**
     * NimbusPost's documented order total for a create-order payload ("How totals are calculated" on
     * CreateOrderRequest), ignoring a declared order_amount. Pure; used to prove the payload reconciles.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function documentedOrderTotal(array $payload): float
    {
        $paise = 0;

        foreach ($payload['items'] ?? [] as $item) {
            $qty = (int) ($item['qty'] ?? 1);
            $taxable = (int) round((float) $item['price'] * 100) * $qty - (int) round((float) ($item['discount_amount'] ?? 0) * 100) * $qty;
            $paise += $taxable + (int) ceil(round($taxable * (float) ($item['tax_rate'] ?? 0) / 100, 6)); // tax rounded UP to the paisa
        }

        $charges = $payload['org_charges'] ?? [];
        foreach (['shipping_charges' => 1, 'cod_charges' => 1, 'other_charges' => 1, 'discount_amount' => -1] as $key => $sign) {
            $paise += $sign * (int) round((float) ($charges[$key] ?? 0) * 100);
        }

        return $paise / 100;
    }

    /**
     * Checkout serviceability: true (deliverable), false (NimbusPost answered "no courier" for this pincode), or null
     * (not checked: NimbusPost disabled/unconfigured, or unavailable). Null must never block an order.
     */
    public function checkoutServiceability(string $pincode, string $paymentType, float $orderAmount, int $weightGrams): ?bool
    {
        if (! $this->nimbus->isConfigured() || ! preg_match('/^\d{6}$/', $pincode)) {
            return null;
        }

        $key = 'nimbuspost.v2.serviceable.'.$pincode.'.'.$paymentType;

        if (($cached = cache()->get($key)) !== null) {
            return (bool) $cached;
        }

        try {
            $serviceable = $this->nimbus->serviceableCouriers($pincode, $paymentType, $orderAmount, $weightGrams, config('nimbuspost.serviceability_package_cm')) !== [];
        } catch (NimbusPostException $e) {
            Log::notice('shipment.serviceability_unknown', ['error' => class_basename($e)]);

            return null;
        }

        cache()->put($key, $serviceable, now()->addMinutes(max(1, (int) config('nimbuspost.serviceability_cache_minutes'))));

        return $serviceable;
    }

    private function schedulePickup(Shipment $shipment): void
    {
        try {
            $pickup = $this->nimbus->requestPickup($shipment->provider_order_id);
            $shipment->update([
                'pickup_requested' => (bool) ($pickup['courier_scheduled'] ?? false),
                'pickup_id' => filled($pickup['pickup_id'] ?? null) ? mb_substr((string) $pickup['pickup_id'], 0, 50) : $shipment->pickup_id,
            ]);
        } catch (NimbusPostException $e) {
            // The booking stands; pickup can be raised from the NimbusPost dashboard.
            Log::warning('shipment.pickup_request_failed', ['shipment_id' => $shipment->id, 'error' => class_basename($e)]);
        }
    }

    private function unconfirmed(Shipment $shipment, Order $order, NimbusPostException $e): Shipment
    {
        // Unknown outcome: NimbusPost may have acted. Keep the slot claimed so nobody books a second time.
        $shipment->update(['status' => Shipment::CREATION_UNCONFIRMED, 'failure_reason' => $e->getMessage()]);
        Log::warning('shipment.creation_unconfirmed', ['order_id' => $order->id, 'shipment_id' => $shipment->id]);

        return $shipment->fresh();
    }

    private function failed(Shipment $shipment, Order $order, NimbusPostException $e): Shipment
    {
        // NimbusPost refused (or answered malformed): nothing was booked. Release the slot so the admin can retry; a
        // NimbusPost order id, if one was created, stays on the row and is re-used by that retry.
        $shipment->update(['status' => Shipment::FAILED, 'active_order_id' => null, 'failure_reason' => mb_substr($e->getMessage(), 0, 500)]);
        Log::warning('shipment.creation_failed', ['order_id' => $order->id, 'shipment_id' => $shipment->id, 'error' => class_basename($e)]);

        return $shipment->fresh();
    }

    private function tenDigitPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return preg_match('/^\d{10}$/', $digits) ? $digits : null;
    }

    /**
     * @param  array<string, mixed>  $stored  package_* columns of an existing shipment
     * @param  array{weight_grams: int, length_cm: float, width_cm: float, height_cm: float}  $entered
     */
    private function samePackage(array $stored, array $entered): bool
    {
        return (int) $stored['package_weight_grams'] === (int) $entered['weight_grams']
            && abs((float) $stored['package_length_cm'] - (float) $entered['length_cm']) < 0.01
            && abs((float) $stored['package_width_cm'] - (float) $entered['width_cm']) < 0.01
            && abs((float) $stored['package_height_cm'] - (float) $entered['height_cm']) < 0.01;
    }

    private function safeUrl(mixed $url): ?string
    {
        $url = trim((string) $url);

        return $url !== '' && preg_match('~^https?://~i', $url) && filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }

    private function date(mixed $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            return null;
        }
    }
}
