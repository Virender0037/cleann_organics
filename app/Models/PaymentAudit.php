<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One manual decision about a payment: who, when, how much. Never changed or deleted afterwards. */
class PaymentAudit extends Model
{
    public const CASH_RECEIVED = 'cash_received';

    public const VERIFIED = 'verified';

    public const REJECTED = 'rejected';

    public const UPDATED_AT = null;

    protected $fillable = ['payment_id', 'user_id', 'admin_name', 'action', 'amount', 'note', 'details', 'ip_address', 'once_key'];

    protected $casts = ['amount' => 'decimal:2', 'details' => 'array'];

    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('Payment audit records cannot be changed or deleted.');
        static::updating($refuse);
        static::deleting($refuse);
    }

    public static function record(Payment $payment, string $action, ?User $admin, ?string $note = null, array $details = [], bool $once = false): self
    {
        return self::create([
            'payment_id' => $payment->id,
            'user_id' => $admin?->id,
            'admin_name' => $admin?->name,
            'action' => $action,
            'amount' => $payment->amount,
            'note' => $note,
            'details' => $details ?: null,
            'ip_address' => request()->ip(),
            'once_key' => $once ? $action.':'.$payment->id : null,
        ]);
    }

    public function label(): string
    {
        return match ($this->action) {
            self::CASH_RECEIVED => 'Cash recorded as received',
            self::VERIFIED => 'Payment verified',
            self::REJECTED => 'Payment rejected',
            default => ucfirst(str_replace('_', ' ', $this->action)),
        };
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
