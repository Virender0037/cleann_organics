<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReturnRequest extends Model
{
    protected $table = 'returns';

    /** Every step, in the order a return goes through them. Rejected ends it early. */
    public const STATUSES = [
        'requested' => 'Requested', 'under_review' => 'Under review', 'approved' => 'Approved', 'rejected' => 'Rejected',
        'pickup_pending' => 'Waiting for pickup', 'picked_up' => 'Picked up', 'in_transit' => 'On the way back', 'received' => 'Received',
        'quality_inspection' => 'Inspected', 'refund_pending' => 'Refund in progress', 'refunded' => 'Refunded', 'closed' => 'Closed',
    ];

    /** Steps staff record by hand while the parcel travels. */
    public const LOGISTICS = ['approved', 'pickup_pending', 'picked_up', 'in_transit', 'received'];

    protected $guarded = ['id'];

    protected $casts = [
        'refund_amount' => 'decimal:2',
        'approved_at' => 'datetime',
        'refunded_at' => 'datetime',
        'rejected_at' => 'datetime',
        'picked_up_at' => 'datetime',
        'received_at' => 'datetime',
        'inspected_at' => 'datetime',
        'closed_at' => 'datetime',
        'pickup_date' => 'date',
    ];

    public function evidence()
    {
        return $this->hasMany(ReturnEvidence::class, 'return_id');
    }

    public function refunds()
    {
        return $this->hasMany(Refund::class, 'return_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(ReturnItem::class, 'return_id');
    }
}
