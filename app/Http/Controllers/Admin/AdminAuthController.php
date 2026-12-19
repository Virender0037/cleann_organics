<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Auth\GuardSession;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Standalone admin login/logout on the `admin` guard: same users table and session cookie as the storefront, but a
 * separate sign-in (see GuardSession). Signing in here never signs anyone in on the storefront, and a storefront
 * sign-in never grants the admin panel. Only role=superadmin accounts that are not inactive may sign in; the
 * `superadmin` middleware re-checks that on every protected route. There is no "remember me" for admins: the
 * admin_session limits in config/auth.php must always apply.
 */
class AdminAuthController extends Controller
{
    public function create(): View
    {
        return view('admin.auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $this->ensureIsNotRateLimited($request);

        $guard = Auth::guard(GuardSession::ADMIN);

        // Check the password first, then the role and status, and only then sign in, so a non-admin or inactive
        // account is never signed in, even for a moment.
        if (! $guard->validate($credentials)) {
            RateLimiter::hit($this->throttleKey($request));

            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        $user = $guard->getLastAttempted();

        if ($user->role !== 'superadmin' || $user->status === 'inactive') {
            RateLimiter::hit($this->throttleKey($request));

            throw ValidationException::withMessages([
                'email' => 'You do not have access to the admin panel.',
            ]);
        }

        RateLimiter::clear($this->throttleKey($request));

        $guard->login($user); // never "remember": admin_session limits must always apply

        // New session id (session-fixation protection). Keeps a storefront sign-in in the same browser.
        $request->session()->regenerate();
        GuardSession::startAdminClock($request, $user);

        $intended = GuardSession::safeAdminUrl($request, $request->session()->pull(GuardSession::ADMIN_INTENDED_KEY));

        return redirect()->to($intended ?? route('admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        // Ends only the admin sign-in: a storefront sign-in in the same browser stays.
        GuardSession::logout($request, GuardSession::ADMIN);

        return redirect()->route('admin.login')->with('success', 'You have been signed out of the admin panel.');
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    protected function ensureIsNotRateLimited(Request $request): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey($request), 5)) {
            return;
        }

        event(new Lockout($request));

        $seconds = RateLimiter::availableIn($this->throttleKey($request));

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    protected function throttleKey(Request $request): string
    {
        return Str::transliterate(Str::lower($request->string('email')).'|'.$request->ip());
    }
}
