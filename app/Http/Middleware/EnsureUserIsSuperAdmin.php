<?php

namespace App\Http\Middleware;

use App\Support\Auth\GuardSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates the entire /admin route group. Must run after the `auth:admin` middleware
 * (which already redirects guests) — this only rejects an authenticated
 * user whose role isn't superadmin, sending them back to the admin login
 * with a generic message rather than a 403 that could imply the route
 * exists to unauthorized users differently than a normal auth redirect.
 */
class EnsureUserIsSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard(GuardSession::ADMIN)->user();

        // The role or status can change after sign-in (another admin demotes or deactivates the account): end the
        // admin sign-in then, rather than leaving a signed-in admin session that every page bounces.
        if ($user?->role !== 'superadmin' || $user->status === 'inactive') {
            if ($user) {
                GuardSession::logout($request, GuardSession::ADMIN);
            }

            return redirect()
                ->route('admin.login')
                ->with('error', 'You do not have access to the admin panel.');
        }

        return $next($request);
    }
}
