<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A guest's saved cart (see GuestCartRecovery). Holds [variant_id => quantity] only, never prices. */
class GuestCart extends Model
{
    protected $fillable = ['token_hash', 'items', 'expires_at'];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'expires_at' => 'datetime',
        ];
    }
}
