<?php

namespace App\Http\Middleware;

use App\Support\Auth\GuardSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin-only session limits, checked on every protected admin route after `auth:admin`:
 *  - idle: signed out after config('auth.admin_session.idle_minutes') without admin activity;
 *  - absolute: signed out config('auth.admin_session.absolute_minutes') after signing in, however active.
 *
 * Storefront requests never reach this middleware, so they can't keep an admin signed in. Background requests
 * (fetch/XHR GETs, prefetches) are allowed through but don't count as activity, so a polling tab can't keep an
 * admin signed in for ever. The clock is started only by a real admin sign-in (GuardSession::startAdminClock); a
 * missing or mismatched clock counts as expired.
 */
class EnsureAdminSessionIsFresh
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard(GuardSession::ADMIN)->user();

        if (! $user) {
            return $next($request); // `auth:admin` runs first; nothing to check without a signed-in admin.
        }

        $clock = $request->session()->get(GuardSession::ADMIN_CLOCK_KEY);
        $now = now()->getTimestamp();

        if (! is_array($clock)
            || ($clock['user_id'] ?? null) !== $user->getAuthIdentifier()
            || ! is_int($clock['authenticated_at'] ?? null)
            || ! is_int($clock['last_activity_at'] ?? null)) {
            return $this->expire($request, 'Please sign in to the admin panel.');
        }

        // Expired only once the limit has fully passed (same rule as Laravel's own session lifetime): at exactly
        // 120 idle minutes the admin is still signed in, at 120 minutes and 1 second they are not.
        if ($now - $clock['authenticated_at'] > $this->minutes('absolute_minutes') * 60) {
            return $this->expire($request, 'For security, admin sessions end '.$this->hours('absolute_minutes').' after signing in. Please sign in again.');
        }

        if ($now - $clock['last_activity_at'] > $this->minutes('idle_minutes') * 60) {
            return $this->expire($request, 'You were signed out of the admin panel after '.$this->minutes('idle_minutes').' minutes of inactivity. Please sign in again.');
        }

        if (! $this->isBackgroundRequest($request)) {
            $clock['last_activity_at'] = $now;
            $request->session()->put(GuardSession::ADMIN_CLOCK_KEY, $clock);
        }

        return $next($request);
    }

    /** fetch/XHR reads and browser prefetches are not the admin doing something. */
    private function isBackgroundRequest(Request $request): bool
    {
        if ($request->headers->get('Sec-Purpose') !== null || $request->headers->get('Purpose') === 'prefetch') {
            return true;
        }

        return $request->isMethodSafe() && ($request->ajax() || $request->expectsJson());
    }

    private function expire(Request $request, string $message): Response
    {
        GuardSession::logout($request, GuardSession::ADMIN);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'session_expired' => true,
                'login_url' => route('admin.login'),
            ], 401);
        }

        if ($request->isMethod('GET') && ! $request->ajax()) {
            $request->session()->put(GuardSession::ADMIN_INTENDED_KEY, $request->fullUrl());
        }

        return redirect()->route('admin.login')->with('error', $message);
    }

    private function minutes(string $key): int
    {
        return max(1, (int) config('auth.admin_session.'.$key));
    }

    private function hours(string $key): string
    {
        $minutes = $this->minutes($key);

        return $minutes % 60 === 0 ? ($minutes / 60).' hours' : $minutes.' minutes';
    }
}
