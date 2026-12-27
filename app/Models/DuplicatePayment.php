<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** A second Razorpay payment for an order that was already paid. It belongs to the customer until it is refunded. */
class DuplicatePayment extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['amount_paise' => 'integer', 'is_test' => 'boolean', 'received_at' => 'datetime'];

    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('A received payment cannot be changed or deleted.');
        static::updating($refuse);
        static::deleting($refuse);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }
}
