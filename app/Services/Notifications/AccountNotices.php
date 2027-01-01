<?php

namespace App\Services\Notifications;

use App\Models\User;

/**
 * Emails about the account itself. Called where the change is made, not from a model event: signing in may re-hash a
 * password, and that is no change the customer made.
 */
class AccountNotices
{
    public function __construct(private Notifier $notifier) {}

    public function welcome(User $user): void
    {
        if ($user->role === null || $user->role === 'customer') {
            $this->send('account_welcome', $user, $user->email);
        }
    }

    public function passwordChanged(User $user): void
    {
        $this->send('account_password_changed', $user, $user->email, [], (string) now()->getTimestamp());
    }

    /** $email: the address to tell, when it is not the present one (a changed address goes to the old one). */
    public function changed(User $user, string $what, ?string $email = null): void
    {
        $this->send('account_security', $user, $email ?? $user->email, ['change' => $what], now()->getTimestamp().':'.substr(md5($what), 0, 6));
    }

    private function send(string $type, User $user, string $email, array $with = [], string $moment = ''): void
    {
        $this->notifier->customer($type, $email, $user, $with + [
            'customer_name' => $user->name ?: 'Customer',
            'order_url' => $user->isStaff() ? route('admin.profile.edit') : route('user-dashboard'),
        ], $moment);
    }
}
