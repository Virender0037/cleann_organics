<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Money going back to a customer. Changed only by App\Services\Orders\RefundService; never deleted. */
class Refund extends Model
{
    public const PENDING = 'pending_approval';

    public const APPROVED = 'approved';

    /** Sent to Razorpay. Stays here until Razorpay says how it ended, also when its answer was lost. */
    public const PROCESSING = 'processing';

    public const PROCESSED = 'processed';

    public const FAILED = 'failed';

    public const REJECTED = 'rejected';

    public const STATUSES = [self::PENDING => 'Waiting for approval', self::APPROVED => 'Approved', self::PROCESSING => 'In progress', self::PROCESSED => 'Processed', self::FAILED => 'Failed', self::REJECTED => 'Rejected'];

    /** These hold their amount: together they can never exceed the payment. */
    public const HOLDING = [self::PENDING, self::APPROVED, self::PROCESSING, self::PROCESSED];

    public const SOURCES = ['cancellation' => 'Cancelled order', 'return' => 'Returned items', 'duplicate_payment' => 'Customer paid twice', 'late_payment' => 'Paid after cancellation', 'manual' => 'Requested by staff', 'razorpay_dashboard' => 'Made in the Razorpay Dashboard'];

    /** The facts of a refund. Only its progress may change. */
    private const FIXED = ['refund_number', 'request_key', 'order_id', 'payment_id', 'amount_paise', 'channel', 'is_test', 'is_duplicate_payment', 'gateway_payment_id', 'source'];

    protected $guarded = ['id'];

    protected $casts = [
        'amount_paise' => 'integer', 'is_test' => 'boolean', 'is_duplicate_payment' => 'boolean', 'outcome_unknown' => 'boolean',
        'approved_at' => 'datetime', 'sent_at' => 'datetime', 'processed_at' => 'datetime', 'failed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (Refund $refund) {
            if ($refund->isDirty(self::FIXED) || $refund->getOriginal('status') === self::PROCESSED) {
                throw new LogicException('A refund\'s amount and payment, and a processed refund, cannot be changed.');
            }
        });
        static::deleting(fn () => throw new LogicException('Refunds cannot be deleted.'));
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function returnRequest()
    {
        return $this->belongsTo(ReturnRequest::class, 'return_id');
    }

    public function cancellation()
    {
        return $this->belongsTo(OrderCancellation::class, 'order_cancellation_id');
    }

    public function events()
    {
        return $this->hasMany(RefundEvent::class)->orderBy('id');
    }

    /** Real money only: Razorpay Test Mode refunds are never part of a total. */
    public function scopeGenuine(Builder $query): Builder
    {
        return $query->where('refunds.is_test', false);
    }

    public function scopeProcessed(Builder $query): Builder
    {
        return $query->where('refunds.status', self::PROCESSED);
    }

    public function statusLabel(): string
    {
        return $this->status === self::PROCESSING && $this->outcome_unknown ? 'Waiting for Razorpay to confirm' : (self::STATUSES[$this->status] ?? $this->status);
    }
}
