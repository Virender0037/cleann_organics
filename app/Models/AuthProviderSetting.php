<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Admin-managed external sign-in configuration (one row per provider). The client secret uses the `encrypted` cast
 * (APP_KEY) and is hidden from array/JSON output. Read it through GoogleSignInConfig, never directly.
 */
class AuthProviderSetting extends Model
{
    protected $fillable = ['provider', 'enabled', 'allow_registration', 'access_mode', 'tester_emails', 'client_id', 'client_secret', 'revision'];

    protected $hidden = ['client_secret'];

    protected $attributes = ['enabled' => false, 'allow_registration' => true, 'access_mode' => 'testers', 'revision' => 0];

    protected function casts(): array
    {
        return [
            'client_secret' => 'encrypted',
            'enabled' => 'boolean',
            'allow_registration' => 'boolean',
            'tester_emails' => 'array',
            'last_verified_at' => 'datetime',
            'revision' => 'integer',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
