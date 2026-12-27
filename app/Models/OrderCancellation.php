<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A request to cancel an order or some of its items, and what was decided. */
class OrderCancellation extends Model
{
    public const REQUESTED = 'requested';

    /** Approved by staff; waiting for the courier to confirm that the booked shipment is cancelled. */
    public const PROCESSING = 'processing';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $guarded = ['id'];

    protected $casts = ['decided_at' => 'datetime', 'courier_asked_at' => 'datetime', 'refund_paise' => 'integer'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function shipment()
    {
        return $this->belongsTo(Shipment::class);
    }

    public function items()
    {
        return $this->hasMany(OrderCancellationItem::class);
    }

    public function refunds()
    {
        return $this->hasMany(Refund::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::REQUESTED, self::PROCESSING], true);
    }
}
