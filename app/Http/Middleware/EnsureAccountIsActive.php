<?php

namespace App\Http\Middleware;

use App\Support\Auth\GuardSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * An account an admin has set to "inactive" (Customers → Edit → Status) is signed out on its next request,
 * including a session restored from a remember-me cookie. Only the storefront login is ended here; admin accounts
 * are checked by EnsureUserIsSuperAdmin.
 */
class EnsureAccountIsActive
{
    public const MESSAGE = 'Your account is inactive. Please contact support for help.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard(GuardSession::WEB)->user();

        if ($user && $user->status === 'inactive') {
            GuardSession::logout($request, GuardSession::WEB);

            if ($request->expectsJson()) {
                return response()->json(['message' => self::MESSAGE, 'login_url' => route('sign-in')], 401);
            }

            return redirect()->route('sign-in')->with('error', self::MESSAGE);
        }

        return $next($request);
    }
}
