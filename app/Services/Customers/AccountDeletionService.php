<?php

namespace App\Services\Customers;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;

/**
 * Deletes a customer account without touching financial history.
 *
 *  - No orders or returns: the account row is deleted.
 *  - Otherwise the row stays as an anonymous placeholder, because orders, payments, returns and shipments hang off
 *    it. Name, email, phone, picture, password and Google link are removed and nobody can sign in to it again. The
 *    email address is free to register a new account, which does not get the old orders.
 *
 * Orders keep their own delivery details (they are the invoice record) until orders:purge-personal-data removes them
 * after the configured retention period. The database also refuses (RESTRICT) to delete a user who has orders.
 */
class AccountDeletionService
{
    /** @return bool True when order records were kept on an anonymous account, false when the account row is gone. */
    public function delete(User $customer): bool
    {
        if ($customer->role === 'superadmin') {
            throw new LogicException('Administrator accounts are not deleted through customer account deletion.');
        }

        // Hashed before the transaction, so the slow hash never holds a database lock.
        $password = Hash::make(Str::random(64));

        [$kept, $avatar] = DB::transaction(function () use ($customer, $password) {
            // The lock makes an order being placed at this moment wait, so it can't slip in after the check below.
            $user = User::query()->lockForUpdate()->findOrFail($customer->id);
            $avatar = $user->avatar;

            $this->removePersonalRows($user);

            if (! $user->orders()->exists() && ! $user->returns()->exists()) {
                $user->delete();

                return [false, $avatar];
            }

            $user->forceFill([
                'name' => 'Deleted customer',
                'email' => 'deleted-'.$user->id.'@deleted.invalid', // .invalid can never receive email
                'phone' => null,
                'avatar' => null,
                'email_verified_at' => null,
                'password' => $password,
                'has_password' => true,
                'provider' => null,
                'provider_id' => null,
                'remember_token' => null,
                'status' => 'inactive',
                'anonymized_at' => now(),
            ])->save();

            return [true, $avatar];
        });

        if (is_string($avatar) && $avatar !== '' && ! Str::startsWith($avatar, ['http://', 'https://'])) {
            Storage::disk('public')->delete($avatar);
        }

        return $kept;
    }

    /** Query builder on purpose: some of these tables have soft deletes, and personal data must really go. */
    private function removePersonalRows(User $user): void
    {
        foreach (['addresses', 'carts', 'wishlists', 'product_reviews', 'social_identities'] as $table) {
            DB::table($table)->where('user_id', $user->id)->delete();
        }

        // A personal voucher must not turn into a public one when its owner is gone.
        DB::table('coupons')->where('user_id', $user->id)->update(['status' => 'inactive', 'updated_at' => now()]);

        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        $user->tokens()->delete();

        // Other devices are signed out at once. With another session driver they end on their next request, because
        // the account is gone or inactive and its password changed.
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }
}
