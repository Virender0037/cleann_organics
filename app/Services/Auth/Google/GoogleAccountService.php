<?php

namespace App\Services\Auth\Google;

use App\Models\SocialIdentity;
use App\Models\User;
use App\Services\Notifications\AccountNotices;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Which customer a verified Google account belongs to. Rules:
 *  - The Google subject id decides, never the email address.
 *  - A matching email on an existing account never links by itself: the caller must first prove they own that
 *    account (its password), because anyone can register an account with someone else's email address.
 *  - Customers only. Admin (superadmin) and inactive accounts are refused on every path.
 *  - Duplicates are prevented by the database's unique keys, so concurrent requests are safe.
 */
class GoogleAccountService
{
    public function __construct(private readonly GoogleSignInConfig $config) {}

    /** The customer to sign in, or null when an existing account must be confirmed first (accountToConfirm()). */
    public function resolve(GoogleIdentity $identity): ?User
    {
        if ($user = $this->linkedUser($identity)) {
            return $user;
        }

        if ($this->accountToConfirm($identity)) {
            return null;
        }

        if (! $this->config->allowsRegistration()) {
            throw new GoogleSignInException('registration_disabled');
        }

        try {
            return $this->register($identity);
        } catch (UniqueConstraintViolationException) {
            // Another request created this account a moment ago: use it, or ask for its password.
            return $this->linkedUser($identity);
        }
    }

    /** The existing customer account with this email address that is not connected to Google yet, if any. */
    public function accountToConfirm(GoogleIdentity $identity): ?User
    {
        $user = User::query()->where('email', $identity->email)->first();

        if ($user) {
            $this->assertMayUseGoogle($user);

            if ($this->identityOf($user)) {
                throw new GoogleSignInException('linked_elsewhere');
            }
        }

        return $user;
    }

    /** Call only after the customer proved they own $user: a password check in this request or just before Google. */
    public function link(User $user, GoogleIdentity $identity): void
    {
        $this->assertMayUseGoogle($user);

        try {
            $this->createIdentity($user, $identity);
            app(AccountNotices::class)->changed($user, 'Google sign-in was connected to your account.');
        } catch (UniqueConstraintViolationException) {
            $owner = $this->findIdentity($identity)?->user_id;

            if ($owner === null) {
                throw new GoogleSignInException('already_linked');
            }

            if ((int) $owner !== (int) $user->id) {
                throw new GoogleSignInException('identity_taken');
            }
            // Otherwise the same link, made by a repeated request.
        }

        // Google has verified this very address, and the customer has just proved the account is theirs.
        if ($user->email_verified_at === null && Str::lower($user->email) === $identity->email) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }
    }

    public function unlink(User $user): void
    {
        if ($this->identityOf($user)?->delete()) {
            app(AccountNotices::class)->changed($user, 'Google sign-in was disconnected from your account.');
        }
    }

    public function identityOf(User $user): ?SocialIdentity
    {
        try {
            return SocialIdentity::query()->where('user_id', $user->id)->where('provider', GoogleSignInConfig::PROVIDER)->first();
        } catch (QueryException) {
            return null; // before the migration has run on a server
        }
    }

    public function assertMayUseGoogle(User $user): void
    {
        if ($user->role !== 'customer') {
            throw new GoogleSignInException('not_customer');
        }

        if ($user->status !== 'active') {
            throw new GoogleSignInException('suspended');
        }
    }

    private function linkedUser(GoogleIdentity $identity): ?User
    {
        $user = $this->findIdentity($identity)?->user;

        if ($user) {
            $this->assertMayUseGoogle($user);
        }

        return $user;
    }

    private function findIdentity(GoogleIdentity $identity): ?SocialIdentity
    {
        return SocialIdentity::query()->with('user')
            ->where('provider', GoogleSignInConfig::PROVIDER)
            ->where('provider_user_id', $identity->subject)
            ->first();
    }

    private function createIdentity(User $user, GoogleIdentity $identity): void
    {
        SocialIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => GoogleSignInConfig::PROVIDER,
            'provider_user_id' => $identity->subject,
        ]);
    }

    /** Both rows or neither: a unique-key conflict on the identity also undoes the new customer. */
    private function register(GoogleIdentity $identity): User
    {
        // Random and discarded: nobody can sign in with it. The customer can set a real password later. Hashed
        // before the transaction, so the slow hash never holds a database lock.
        $password = Hash::make(Str::random(64));

        $user = DB::transaction(function () use ($identity, $password) {
            $user = new User;
            $user->forceFill([
                'name' => $identity->name,
                'email' => $identity->email,
                'email_verified_at' => now(),
                'password' => $password,
                'has_password' => false,
                'role' => 'customer',
                'status' => 'active',
            ])->save();

            $this->createIdentity($user, $identity);

            return $user;
        });

        event(new Registered($user));

        return $user;
    }
}
