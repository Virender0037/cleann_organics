<?php

namespace App\Models;

use App\Services\Finance\OrderMoney;
use App\Support\AdminAccess;
use App\Support\AdminRoles;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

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

    /** May sign in to the admin panel at all (what they may do there: canAdmin()). */
    public function isStaff(): bool
    {
        return in_array($this->role, ['superadmin', 'staff'], true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'superadmin';
    }

    /** One admin permission, e.g. "orders.update". Inactive accounts and customers never have any. */
    public function canAdmin(string $permission): bool
    {
        if (! $this->isStaff() || $this->status === 'inactive') {
            return false;
        }

        return $this->isSuperAdmin()
            ? in_array($permission, AdminAccess::permissions(), true)
            : $this->checkPermissionTo($permission, AdminAccess::GUARD);
    }

    public function adminRoleName(): ?string
    {
        return match ($this->role) {
            'superadmin' => AdminRoles::SUPER_ADMIN,
            'staff' => $this->roles->first()?->name ?? 'No role',
            default => null,
        };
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

    /** Adds total_spent: payments received minus processed refunds, real money only. */
    public function scopeWithSpending($query)
    {
        if ($query->getQuery()->columns === null) {
            $query->select('users.*');
        }

        return $query->selectSub(OrderMoney::spentBy(), 'total_spent');
    }
}
