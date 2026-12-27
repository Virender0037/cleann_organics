<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Who changed or tested an outside service's settings. Only field names and fixed messages, never a secret. */
class IntegrationAudit extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['integration', 'user_id', 'admin_name', 'action', 'details', 'ip_address'];

    protected $casts = ['details' => 'array'];

    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('Integration history cannot be changed or deleted.');
        static::updating($refuse);
        static::deleting($refuse);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
