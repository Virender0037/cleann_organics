<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Admin-managed payment gateway configuration (one row per gateway). Secrets use the `encrypted` cast (APP_KEY), so
 * they are unreadable in the database and in backups without the key, and are hidden from array/JSON output.
 * Read it through App\Services\Payment\RazorpayConfig, never directly.
 */
class PaymentGatewaySetting extends Model
{
    public const SECRET_FIELDS = [
        'test_key_secret', 'test_webhook_secret', 'test_previous_key_secret',
        'live_key_secret', 'live_webhook_secret', 'live_previous_key_secret',
    ];

    protected $fillable = [
        'gateway', 'enabled', 'mode',
        'test_key_id', 'test_key_secret', 'test_webhook_secret', 'test_previous_key_id', 'test_previous_key_secret',
        'live_key_id', 'live_key_secret', 'live_webhook_secret', 'live_previous_key_id', 'live_previous_key_secret',
        'connection_status', 'connection_message', 'connection_mode', 'last_checked_at', 'updated_by', 'revision',
    ];

    protected $hidden = self::SECRET_FIELDS;

    protected function casts(): array
    {
        return array_fill_keys(self::SECRET_FIELDS, 'encrypted') + [
            'enabled' => 'boolean',
            'last_checked_at' => 'datetime',
            'revision' => 'integer',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
