<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Order extends Model
{
    protected $fillable = [
        'user_id',
        'address_id',
        'coupon_id',

        'order_number',

        'subtotal',
        'discount_amount',
        'shipping_amount',
        'tax_amount',
        'grand_total',

        'payment_method',
        'payment_status',

        'order_status',

        'notes',

        // Immutable delivery snapshot — frozen at placement, never a live
        // reference to the addresses table (see the add_delivery_snapshot
        // migration). address_id stays only as an admin back-reference.
        'shipping_name',
        'shipping_phone',
        'shipping_address_line_1',
        'shipping_address_line_2',
        'shipping_city',
        'shipping_state',
        'shipping_country',
        'shipping_pincode',

        'billing_same_as_shipping',
        'billing_name',
        'billing_phone',
        'billing_address_line_1',
        'billing_address_line_2',
        'billing_city',
        'billing_state',
        'billing_country',
        'billing_pincode',

        'shipping_zone_name',

        'confirmed_at',
        'packed_at',
        'shipped_at',
        'delivered_at',
        'cancelled_at',
    ];

    protected $casts = [
        'original_totals' => 'array',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'shipping_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'grand_total' => 'decimal:2',

        'billing_same_as_shipping' => 'boolean',

        'confirmed_at' => 'datetime',
        'packed_at' => 'datetime',
        'shipped_at' => 'datetime',
        'delivered_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'payment_expires_at' => 'datetime',
        'payment_checked_at' => 'datetime',
        'expired_at' => 'datetime',
    ];

    /** Closed because it was not paid in time (UnpaidOrders). An order that was paid late after all is not expired. */
    public function isExpired(): bool
    {
        return $this->order_status === 'cancelled' && $this->expired_at !== null && $this->cancelled_at?->equalTo($this->expired_at);
    }

    /** The time to pay online is over, and the order is still open. */
    public function isPaymentOverdue(): bool
    {
        return $this->order_status === 'pending' && $this->payment_method === 'razorpay' && $this->payment_expires_at?->isPast()
            && ! in_array($this->payment_status, [...self::MONEY_RECEIVED, 'refunded'], true);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function address()
    {
        return $this->belongsTo(Address::class);
    }

    public function coupon()
    {
        return $this->belongsTo(Coupon::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payment()
    {
        return $this->hasOne(Payment::class);
    }

    /** Everything except orders paid (or being paid) in Razorpay Test Mode. Every money total must use this. */
    public function scopeGenuine(Builder $query): Builder
    {
        return $query->whereDoesntHave('payment', fn (Builder $payment) => $payment->testMode());
    }

    /** Orders whose money was really received and not completely given back. What is left of it: RevenueLedger. */
    public function scopeRevenue(Builder $query): Builder
    {
        return $query->whereIn('orders.payment_status', self::MONEY_RECEIVED)->genuine();
    }

    /** The most recent shipment attempt, for lists. */
    public function latestShipment()
    {
        return $this->hasOne(Shipment::class)->latestOfMany();
    }

    /**
     * What has happened to this order, oldest first, from stored timestamps only (nothing is guessed). `by` says who or
     * what recorded it, `track` which of the separate statuses it belongs to.
     *
     * @return list<array{at: Carbon, text: string, detail: ?string, by: ?string, track: string}>
     */
    public function history(): array
    {
        $events = collect([[$this->created_at, 'Order placed', $this->paymentMethodLabel(), 'Customer', 'order']]);

        $payment = $this->payment;
        $online = $payment?->payment_method === 'razorpay';
        $events->push([$payment?->submitted_at, 'Payment reference submitted', $payment?->upi_reference, 'Customer', 'payment']);
        $events->push([$payment?->paid_at, $payment?->isTestMode() ? 'Test payment recorded (no real money)' : 'Payment received', $payment ? '₹'.number_format((float) $payment->amount, 2) : null, $online ? 'Razorpay' : 'Staff', 'payment']);
        $events->push([$payment?->refunded_at, 'Payment refunded', null, null, 'payment']);

        $events->push([$this->expired_at, 'Not paid in time, items back in stock', $this->isExpired() ? $this->cancellation_reason : 'Paid later: the order goes on', 'System', 'order']);

        foreach (['confirmed', 'packed', 'shipped', 'delivered', ...($this->isExpired() ? [] : ['cancelled'])] as $status) {
            $events->push([$this->{$status.'_at'}, 'Order '.$status, $status === 'cancelled' ? $this->cancellation_reason : null, $status === 'confirmed' && $online ? 'System' : 'Staff', 'order']);
        }

        foreach ($this->shipments as $shipment) {
            $name = trim(($shipment->courier_name ?? 'Courier').($shipment->awb_number ? ' · AWB '.$shipment->awb_number : ''));
            $shipment->booked_at
                ? $events->push([$shipment->booked_at, 'Shipment booked', $name, 'NimbusPost', 'shipment'])
                : $events->push([$shipment->created_at, 'Shipment attempt: '.$shipment->adminStatusLabel(), $shipment->failure_reason, 'NimbusPost', 'shipment']);
            $events->push([$shipment->delivered_at, 'Courier delivered the shipment', $name, 'NimbusPost', 'shipment']);
            $events->push([$shipment->cancelled_at, 'Shipment cancelled', $name, 'NimbusPost', 'shipment']);
        }

        foreach ($this->cancellations as $cancellation) {
            $what = $cancellation->scope === 'partial' ? 'Some items' : 'Whole order';
            $events->push([$cancellation->created_at, 'Cancellation requested', $what.': '.$cancellation->reason, $cancellation->requested_by_type === 'staff' ? $cancellation->requester_name : 'Customer', 'cancellation']);
            $events->push([$cancellation->courier_asked_at, 'NimbusPost asked to cancel the shipment', null, $cancellation->decider_name, 'cancellation']);
            $events->push([$cancellation->decided_at, 'Cancellation '.$cancellation->status, $cancellation->decision_note, $cancellation->decider_name, 'cancellation']);
        }

        foreach ($this->returns as $return) {
            $number = '#'.$return->return_number;
            $events->push([$return->created_at, 'Return requested', $number, $return->created_by_name ?? 'Customer', 'return']);
            $events->push([$return->approved_at, 'Return approved', $number, $return->decider_name, 'return']);
            $events->push([$return->rejected_at, 'Return rejected', $number, $return->decider_name, 'return']);
            $events->push([$return->picked_up_at, 'Return picked up', $number, 'Staff', 'return']);
            $events->push([$return->received_at, 'Return received', $number, 'Staff', 'return']);
            $events->push([$return->inspected_at, 'Return inspected', $number, $return->inspector_name, 'return']);
            $events->push([$return->refunded_at, 'Return refunded', '₹'.number_format((float) $return->refund_amount, 2), null, 'return']);
            $events->push([$return->closed_at, 'Return closed', $number, 'Staff', 'return']);
        }

        foreach ($this->refunds as $refund) {
            foreach ($refund->events as $event) {
                $events->push([$event->created_at, 'Refund '.str_replace('_', ' ', $event->event), Money::show($refund->amount_paise).' · '.$refund->refund_number, $event->actor_name, 'refund']);
            }
        }

        return $events->filter(fn (array $event) => $event[0] !== null)
            ->sortBy(fn (array $event) => $event[0]->getTimestamp())
            ->map(fn (array $event) => ['at' => $event[0], 'text' => $event[1], 'detail' => $event[2], 'by' => $event[3], 'track' => $event[4]])
            ->values()->all();
    }

    public function shipments()
    {
        return $this->hasMany(Shipment::class)->latest('id');
    }

    /** The live courier booking (not failed/cancelled), if any. */
    public function activeShipment()
    {
        return $this->hasOne(Shipment::class, 'active_order_id');
    }

    /**
     * Payment gate for fulfilment (packing, shipping, delivering, booking a courier):
     *  - COD: the order must be confirmed (collected on delivery);
     *  - everything else (Razorpay, Manual UPI, Bank Transfer, legacy UPI): the payment must be verified/paid.
     * Returns null when allowed, otherwise the reason (shown to admins).
     */
    public function fulfilmentBlockedReason(): ?string
    {
        if ($this->order_status === 'cancelled') {
            return 'This order is cancelled.';
        }

        if ($this->payment_method === 'cod') {
            return $this->order_status === 'pending' ? 'Confirm this Cash on Delivery order first.' : null;
        }

        // Paid through Razorpay Test Mode: no real money was received, so it must never become a real shipment.
        if ($this->isRazorpayTestPayment()) {
            return 'This order was paid in Razorpay Test Mode (no real money). It cannot be shipped.';
        }

        if ($this->cancellations()->where('status', OrderCancellation::PROCESSING)->exists()) {
            return 'This order is being cancelled.';
        }

        if (! in_array($this->payment_status, self::MONEY_RECEIVED, true)) {
            return match ($this->payment_method) {
                'manual_upi' => 'The Manual UPI payment has not been verified yet (Sales → Payments).',
                'bank_transfer' => 'The bank transfer has not been verified yet (Sales → Payments).',
                'razorpay' => 'The Razorpay payment has not been received.',
                default => 'The payment has not been received.',
            };
        }

        return null;
    }

    /**
     * True when this order's Razorpay payment was created in Test Mode (payments.gateway_mode; payments from before
     * modes were recorded used the .env key).
     */
    public function isRazorpayTestPayment(): bool
    {
        return $this->payment_method === 'razorpay' && (bool) $this->payment?->isTestMode();
    }

    public function cancellations()
    {
        return $this->hasMany(OrderCancellation::class)->latest('id');
    }

    public function openCancellation()
    {
        return $this->hasOne(OrderCancellation::class, 'open_order_id');
    }

    public function refunds()
    {
        return $this->hasMany(Refund::class)->orderBy('id');
    }

    public function returns()
    {
        return $this->hasMany(ReturnRequest::class, 'order_id');
    }

    /**
     * The voucher this order earned (order >= the gift/voucher threshold,
     * issued on delivery). Null until then, or if it never qualified.
     */
    public function earnedVoucher()
    {
        return $this->hasOne(Coupon::class, 'source_order_id');
    }

    /** Statuses that count as "in progress" — everything not finished or cancelled. */
    /** Every order status, in the order an order goes through them. */
    public const STATUSES = ['pending', 'confirmed', 'packed', 'shipped', 'delivered', 'cancelled'];

    public const MONEY_RECEIVED = ['paid', 'partially_refunded'];

    public const PAYMENT_STATUSES = ['pending', 'paid', 'failed', 'partially_refunded', 'refunded'];

    public const ACTIVE_STATUSES = ['pending', 'confirmed', 'packed', 'shipped'];

    public function scopeActive($query)
    {
        return $query->whereIn('order_status', self::ACTIVE_STATUSES);
    }

    /**
     * Customer-facing payment wording. The stored payment_status stays
     * technically 'pending' for COD until cash is collected, but showing a
     * customer "Pending" reads like a failed order — so COD says what is
     * actually true. Admin screens keep using the raw payment_status.
     */
    public function customerPaymentLabel(): string
    {
        if ($this->payment_method === 'cod') {
            return match (true) {
                $this->payment_status === 'paid' => 'Paid',
                $this->payment_status === 'partially_refunded' => 'Paid, partly refunded',
                $this->order_status === 'cancelled' => 'Cancelled',
                $this->payment_status === 'refunded' => 'Refunded',
                default => 'Payment on Delivery',
            };
        }

        if ($this->isExpired() && in_array($this->payment_status, ['pending', 'failed'], true)) {
            return 'Not paid';
        }

        return $this->payment_status === 'partially_refunded' ? 'Paid, partly refunded' : ucfirst($this->payment_status);
    }

    /**
     * The frozen shipping address for this order, as a plain array — always
     * read this (never $order->address) for anything a customer or admin
     * sees about where the order went.
     *
     * @return array<string, string|null>
     */
    public function shippingSnapshot(): array
    {
        return [
            'name' => $this->shipping_name,
            'phone' => $this->shipping_phone,
            'address_line_1' => $this->shipping_address_line_1,
            'address_line_2' => $this->shipping_address_line_2,
            'city' => $this->shipping_city,
            'state' => $this->shipping_state,
            'country' => $this->shipping_country,
            'pincode' => $this->shipping_pincode,
        ];
    }

    /**
     * The frozen billing address. When billing_same_as_shipping (the only
     * case Phase I produces), this is the shipping snapshot; a later phase
     * that collects a distinct billing address fills billing_* and flips the
     * flag, and this starts returning those instead — no caller changes.
     *
     * @return array<string, string|null>
     */
    public function billingSnapshot(): array
    {
        if ($this->billing_same_as_shipping) {
            return $this->shippingSnapshot();
        }

        return [
            'name' => $this->billing_name,
            'phone' => $this->billing_phone,
            'address_line_1' => $this->billing_address_line_1,
            'address_line_2' => $this->billing_address_line_2,
            'city' => $this->billing_city,
            'state' => $this->billing_state,
            'country' => $this->billing_country,
            'pincode' => $this->billing_pincode,
        ];
    }

    /** The payment method in words, as shown to customers and in the admin panel. */
    public function paymentMethodLabel(): string
    {
        return match ($this->payment_method) {
            'cod' => 'Cash on Delivery',
            'razorpay' => 'Razorpay (online)',
            'bank_transfer' => 'Bank Transfer',
            'manual_upi', 'upi' => 'UPI',
            default => ucwords(str_replace('_', ' ', (string) $this->payment_method)),
        };
    }
}
