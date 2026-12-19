<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasApiTokens, HasRoles;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'role',
        'status',
        'provider',
        'provider_id',
        'avatar',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'has_password' => 'boolean',
            'anonymized_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // A customer who registered with Google and now gets a password, by any route (reset link, account page).
        static::updating(function (User $user) {
            if ($user->getOriginal('has_password') === false && $user->isDirty('password')) {
                $user->has_password = true;
            }
        });
    }

    /** False only for customers who registered with Google and never chose a password. */
    public function hasPassword(): bool
    {
        return $this->has_password !== false;
    }

    public function addresses()
    {
        return $this->hasMany(Address::class);
    }

    public function wishlists()
    {
        return $this->hasMany(Wishlist::class);
    }

    public function cart()
    {
        return $this->hasOne(Cart::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function reviews()
    {
        return $this->hasMany(ProductReview::class);
    }

    public function returns()
    {
        return $this->hasMany(ReturnRequest::class);
    }

    public function blogs()
    {
        return $this->hasMany(Blog::class);
    }
}