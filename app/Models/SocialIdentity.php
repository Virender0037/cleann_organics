<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An external sign-in account linked to a customer. `provider_user_id` is the provider's permanent account id
 * (Google's `sub`), never the email address. Written only by App\Services\Auth\Google\GoogleAccountService.
 */
class SocialIdentity extends Model
{
    protected $fillable = ['user_id', 'provider', 'provider_user_id'];

    protected $hidden = ['provider_user_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
