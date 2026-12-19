<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Who changed a payment gateway's configuration, and what. `details` never contains a secret value. */
class PaymentGatewayAudit extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['gateway', 'user_id', 'action', 'details', 'ip_address'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
