<?php

namespace App\Support\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The storefront (`web`) and admin panel (`admin`) logins share one session cookie but keep separate session keys.
 * This class is the only place that knows those keys, so ending one login never ends the other, and the admin
 * sign-in clock lives in one place.
 */
final class GuardSession
{
    public const WEB = 'web';

    public const ADMIN = 'admin';

    /** Admin sign-in clock: ['user_id' => int, 'authenticated_at' => unix, 'last_activity_at' => unix]. */
    public const ADMIN_CLOCK_KEY = 'admin_auth';

    /** Where to send an admin after signing in again. Kept apart from the storefront's url.intended. */
    public const ADMIN_INTENDED_KEY = 'admin_intended';

    /**
     * Starts the admin clock. Called only after a successful admin sign-in (AdminAuthController::store): nothing
     * else may reset authenticated_at.
     */
    public static function startAdminClock(Request $request, Authenticatable $user): void
    {
        $now = now()->getTimestamp();

        $request->session()->put(self::ADMIN_CLOCK_KEY, [
            'user_id' => $user->getAuthIdentifier(),
            'authenticated_at' => $now,
            'last_activity_at' => $now,
        ]);
    }

    /**
     * Signs one guard out and gives the session a new id and CSRF token. The other guard's sign-in survives;
     * everything else in the session (cart, coupon, flash, intended URLs) is discarded, as a normal logout does.
     */
    public static function logout(Request $request, string $guard): void
    {
        $other = $guard === self::ADMIN ? self::WEB : self::ADMIN;

        // logoutCurrentDevice() does not rotate the user's remember token, so signing out of the admin panel can't
        // invalidate the same person's storefront "remember me" cookie on another device. The storefront logout
        // keeps Laravel's normal logout() (it ends this browser's remember-me cookie and rotates the token).
        if ($guard === self::ADMIN) {
            Auth::guard($guard)->logoutCurrentDevice();
        } else {
            Auth::guard($guard)->logout();
        }

        $keep = Auth::guard($other)->check()
            ? array_intersect_key($request->session()->all(), array_flip(self::keysFor($other)))
            : [];

        $request->session()->invalidate();

        foreach ($keep as $key => $value) {
            $request->session()->put($key, $value);
        }

        $request->session()->regenerateToken();
    }

    /** Session keys that belong to a guard's sign-in. */
    public static function keysFor(string $guard): array
    {
        $keys = [
            Auth::guard($guard)->getName(),   // login_<guard>_<hash>: the signed-in user id
            'password_hash_'.$guard,          // AuthenticateSession's password-change check
        ];

        if ($guard === self::ADMIN) {
            $keys[] = self::ADMIN_CLOCK_KEY;
            $keys[] = self::ADMIN_INTENDED_KEY;
        }

        return $keys;
    }

    /** An /admin URL on this host that is safe to return to after sign-in, or null. */
    public static function safeAdminUrl(Request $request, ?string $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        $parts = parse_url($url);

        if ($parts === false || ($parts['host'] ?? null) !== $request->getHost()) {
            return null;
        }

        $path = '/'.ltrim((string) ($parts['path'] ?? ''), '/');
        $base = rtrim($request->getBasePath(), '/');
        $relative = $base !== '' && str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;

        if (! preg_match('#^/admin(/|$)#', $relative) || preg_match('#^/admin/(login|logout)(/|$)#', $relative)) {
            return null;
        }

        return $url;
    }

    /**
     * The page a customer was on before signing in, only when it is a storefront page of this site: never another
     * host, the admin panel or a sign-in page. Null = use the default page.
     */
    public static function safeStorefrontUrl(Request $request, mixed $url): ?string
    {
        if (! is_string($url) || $url === '' || preg_match('/[\\\\\x00-\x20]/', $url)) {
            return null;
        }

        $parts = parse_url($url);

        if ($parts === false || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || ($parts['host'] ?? null) !== $request->getHost()) {
            return null;
        }

        return preg_match('#/(sign-in|create-account|login|register|logout|admin|auth)(/|$)#', $parts['path'] ?? '/') ? null : $url;
    }
}
