<?php

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Stands in for "enter your current password" for customers who registered with Google and have none: they choose
 * their connected Google account again, and may then make one sensitive change within ten minutes.
 */
final class GoogleConfirmation
{
    private const KEY = 'google_confirmed';

    private const TTL_SECONDS = 600;

    public static function record(Request $request, User $user): void
    {
        $request->session()->put(self::KEY, ['user_id' => $user->id, 'at' => now()->getTimestamp()]);
    }

    public static function isRecent(Request $request): bool
    {
        $confirmed = $request->session()->get(self::KEY);

        return is_array($confirmed)
            && $confirmed['user_id'] === $request->user()?->id
            && $confirmed['at'] >= now()->getTimestamp() - self::TTL_SECONDS;
    }

    /** Uses the confirmation up, so it covers one change only. */
    public static function forget(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }
}
