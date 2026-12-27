<?php

namespace App\Models;

use App\Services\Payment\RazorpayConfig;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = [
        'order_id',
        'transaction_id',
        'payment_method',
        'amount',
        'status',
        'admin_note',
        'failure_reason',
        'meta',
        'gateway_order_id',
        'gateway_mode',
        'gateway_key_id',
        'gateway_payment_id',
        'gateway_signature',
        'paid_at',
        'refunded_at',
        'upi_reference',
        'proof_path',
        'submitted_at',
        'rejected_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'meta' => 'array',
        'paid_at' => 'datetime',
        'refunded_at' => 'datetime',
        'submitted_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    /** Made in Razorpay Test Mode (payments from before modes were recorded used the .env key): no real money moved. */
    public function isTestMode(): bool
    {
        return $this->payment_method === 'razorpay'
            && ($this->gateway_mode ?? ($this->gateway_order_id ? app(RazorpayConfig::class)->legacyMode() : null)) === 'test';
    }

    /** The same rule as isTestMode(), for queries. */
    public function scopeTestMode(Builder $query): Builder
    {
        $legacyIsTest = app(RazorpayConfig::class)->legacyMode() === 'test';

        return $query->where('payments.payment_method', 'razorpay')->where(fn (Builder $q) => $q
            ->where('payments.gateway_mode', 'test')
            ->when($legacyIsTest, fn (Builder $q) => $q->orWhere(fn (Builder $q) => $q
                ->whereNull('payments.gateway_mode')->whereNotNull('payments.gateway_order_id'))));
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function refunds()
    {
        return $this->hasMany(Refund::class)->orderBy('id');
    }

    /** Processed refunds of this payment. Not those of a second payment for the same order. */
    public function refundedPaise(): int
    {
        return (int) $this->refunds->where('status', Refund::PROCESSED)->where('is_duplicate_payment', false)->sum('amount_paise');
    }

    /** Manual decisions by staff, oldest first. */
    public function audits()
    {
        return $this->hasMany(PaymentAudit::class)->oldest('id');
    }
}
