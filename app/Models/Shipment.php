<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One courier booking for an order (provider: NimbusPost). Shipment status is its own track — it never writes
 * orders.payment_status, and orders.order_status is only advanced by explicit, guarded code (FulfilmentService).
 */
class Shipment extends Model
{
    public const PROVIDER_NIMBUSPOST = 'nimbuspost';

    // Internal statuses.
    public const CREATING = 'creating';                      // request in flight (holds the duplicate guard)

    public const CREATION_UNCONFIRMED = 'creation_unconfirmed'; // NimbusPost timed out: booking may exist — check the panel

    public const FAILED = 'failed';                          // NimbusPost refused; safe to retry

    public const BOOKED = 'booked';

    public const PENDING_PICKUP = 'pending_pickup';

    public const IN_TRANSIT = 'in_transit';

    public const EXCEPTION = 'exception';                    // NDR / delivery exception

    public const OUT_FOR_DELIVERY = 'out_for_delivery';

    public const DELIVERED = 'delivered';

    public const RTO = 'rto';

    public const RTO_IN_TRANSIT = 'rto_in_transit';

    public const RTO_DELIVERED = 'rto_delivered';

    public const CANCELLED = 'cancelled';

    /**
     * NimbusPost v2 order statuses from the official reference's "Order lifecycle" table (tracking `orderStatus`,
     * booking/cancel `order_status`) → internal status. Only statuses with a matching internal status are mapped;
     * the closed `lost`, `damaged`, `rto_lost`, `rto_damaged` have none and, like any undocumented value, stay raw
     * in provider_status. `created` is handled by FulfilmentService (an AWB'd shipment whose order is back at
     * `created` was cancelled in the NimbusPost panel). A delivered SHIPMENT never marks the ORDER delivered —
     * admins still do that.
     */
    public const NIMBUSPOST_ORDER_STATUSES = [
        'booked' => self::BOOKED,
        'pickup_scheduled' => self::PENDING_PICKUP,
        'pickup_rescheduled' => self::PENDING_PICKUP,
        'pickup_pending' => self::PENDING_PICKUP,
        'out_for_pickup' => self::PENDING_PICKUP,
        'pickup_failed' => self::PENDING_PICKUP,
        'pickup_exception' => self::PENDING_PICKUP,
        'pickup_completed' => self::IN_TRANSIT,
        'in_transit' => self::IN_TRANSIT,
        'reached_at_destination' => self::IN_TRANSIT,
        'out_for_delivery' => self::OUT_FOR_DELIVERY,
        'delivered' => self::DELIVERED,
        'ndr' => self::EXCEPTION,
        'exception' => self::EXCEPTION,
        'rto_initiated' => self::RTO,
        'rto_undelivered' => self::RTO,
        'rto_in_transit' => self::RTO_IN_TRANSIT,
        'rto_out_for_delivery' => self::RTO_IN_TRANSIT,
        'rto_delivered' => self::RTO_DELIVERED,
        'cancelled' => self::CANCELLED,
    ];

    /** Statuses that no longer hold the one-live-shipment-per-order guard. */
    public const RELEASED = [self::FAILED, self::CANCELLED];

    /** Nothing further will happen to these. */
    public const TERMINAL = [self::FAILED, self::CANCELLED, self::DELIVERED, self::RTO_DELIVERED];

    /** Cancellation is offered only before the courier has the parcel. */
    public const CANCELLABLE = [self::BOOKED, self::PENDING_PICKUP];

    /** Tracking can be refreshed for these (they have an AWB and may still change). */
    public const TRACKABLE = [self::BOOKED, self::PENDING_PICKUP, self::IN_TRANSIT, self::EXCEPTION, self::OUT_FOR_DELIVERY, self::RTO, self::RTO_IN_TRANSIT];

    private const CUSTOMER_LABELS = [
        self::BOOKED => 'Shipment booked',
        self::PENDING_PICKUP => 'Awaiting courier pickup',
        self::IN_TRANSIT => 'In transit',
        self::EXCEPTION => 'Delivery attempt issue',
        self::OUT_FOR_DELIVERY => 'Out for delivery',
        self::DELIVERED => 'Delivered',
        self::RTO => 'Returning to seller',
        self::RTO_IN_TRANSIT => 'Returning to seller',
        self::RTO_DELIVERED => 'Returned to seller',
        self::CANCELLED => 'Shipment cancelled',
    ];

    protected $fillable = [
        'order_id', 'provider', 'active_order_id', 'status', 'provider_status', 'payment_type', 'cod_amount',
        'provider_order_id', 'provider_shipment_id', 'awb_number', 'courier_id', 'courier_name', 'label_url',
        'manifest_url', 'pickup_requested', 'package_weight_grams', 'package_length_cm', 'package_width_cm',
        'package_height_cm', 'tracking_history', 'rto_awb', 'ndr_reason', 'failure_reason', 'booked_at',
        'delivered_at', 'cancelled_at', 'last_synced_at', 'tracking_url', 'estimated_delivery_at', 'pickup_id',
    ];

    protected $casts = [
        'cod_amount' => 'decimal:2',
        'pickup_requested' => 'boolean',
        'package_weight_grams' => 'integer',
        'package_length_cm' => 'decimal:2',
        'package_width_cm' => 'decimal:2',
        'package_height_cm' => 'decimal:2',
        'tracking_history' => 'array',
        'booked_at' => 'datetime',
        'delivered_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'last_synced_at' => 'datetime',
        'estimated_delivery_at' => 'datetime',
    ];

    /** NimbusPost's own text for the most recent tracking event (e.g. "in transit"), if any. */
    public function latestUpdate(): ?array
    {
        $history = $this->tracking_history ?? [];

        return $history === [] ? null : end($history);
    }

    /** A tracking event time (ISO 8601 from v2) as "13 Jun 2026, 4:00 PM" in the app timezone; raw text if unparsable. */
    public static function eventTime(?string $value): string
    {
        if (blank($value)) {
            return '';
        }

        try {
            return Carbon::parse($value)->timezone(config('app.timezone'))->format('d M Y, g:i A');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    /** The official NimbusPost tracking page, only if it is a well-formed https URL. */
    public function safeTrackingUrl(): ?string
    {
        $url = trim((string) $this->tracking_url);

        return $url !== '' && str_starts_with(strtolower($url), 'https://') && filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    /** Booked with the courier (has an AWB) — what a customer may see. */
    public function isVisibleToCustomer(): bool
    {
        return $this->awb_number !== null && array_key_exists($this->status, self::CUSTOMER_LABELS);
    }

    public function customerStatusLabel(): string
    {
        return self::CUSTOMER_LABELS[$this->status] ?? 'Preparing for dispatch';
    }

    /** Plain wording for a stored status, for lists and charts. */
    public static function statusLabel(string $status): string
    {
        return (new self(['status' => $status]))->adminStatusLabel();
    }

    public function adminStatusLabel(): string
    {
        return match ($this->status) {
            self::CREATING => 'Creating…',
            self::CREATION_UNCONFIRMED => 'Unconfirmed — check NimbusPost',
            self::FAILED => 'Failed',
            default => self::CUSTOMER_LABELS[$this->status] ?? ucfirst(str_replace('_', ' ', $this->status)),
        };
    }

    public function isCancellable(): bool
    {
        return in_array($this->status, self::CANCELLABLE, true) && $this->awb_number !== null;
    }

    public function isTrackable(): bool
    {
        return in_array($this->status, self::TRACKABLE, true) && $this->awb_number !== null;
    }
}
