<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Optional, one-off at deploy: ends every existing "remember me" sign-in. Remember-me cookies issued before the
 * 30-day limit (AUTH_REMEMBER_MINUTES) were set for 400 days, and the server can't tell a cookie's age, so this is
 * the only way to apply the new limit to them at once. Clearing users.remember_token makes every such cookie
 * invalid; people stay signed in for as long as their current session lasts, then sign in again. Passwords and
 * sessions are untouched. Without --force it only reports how many accounts would be affected.
 */
class ResetRememberTokens extends Command
{
    protected $signature = 'auth:reset-remember-tokens {--force : Actually clear the tokens}';

    protected $description = 'End all existing "remember me" sign-ins (dry run unless --force)';

    public function handle(): int
    {
        $query = User::query()->whereNotNull('remember_token');
        $count = $query->count();

        if (! $this->option('force')) {
            $this->info("{$count} account(s) have a remember-me token. Nothing changed (dry run); add --force to clear them.");

            return self::SUCCESS;
        }

        // A query update: no model events, and updated_at is left alone on purpose.
        $cleared = $query->toBase()->update(['remember_token' => null]);

        $this->info("Cleared the remember-me token of {$cleared} account(s).");

        return self::SUCCESS;
    }
}
