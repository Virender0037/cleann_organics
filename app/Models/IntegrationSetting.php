<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Admin-managed settings of one outside service. `secrets` is encrypted (APP_KEY) and never part of array or JSON output. */
class IntegrationSetting extends Model
{
    public const NIMBUSPOST = 'nimbuspost';

    public const EMAIL = 'email';

    protected $fillable = ['integration', 'enabled', 'options', 'secrets', 'check_status', 'check_message', 'checked_at', 'revision', 'updated_by'];

    protected $hidden = ['secrets'];

    protected $casts = ['enabled' => 'boolean', 'options' => 'array', 'secrets' => 'encrypted:array', 'checked_at' => 'datetime', 'revision' => 'integer'];

    public function option(string $key): mixed
    {
        return ($this->options ?? [])[$key] ?? null;
    }

    /** '' when none is saved, or when it cannot be read any more (APP_KEY changed since). */
    public function secret(string $key): string
    {
        try {
            return (string) (($this->secrets ?? [])[$key] ?? '');
        } catch (DecryptException) {
            return '';
        }
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
