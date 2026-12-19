<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\Google\GoogleAccountService;
use App\Services\Auth\Google\GoogleIdentity;
use App\Services\Auth\Google\GoogleOAuthFlow;
use App\Services\Auth\Google\GoogleSignInConfig;
use App\Services\Auth\Google\GoogleSignInException;
use App\Services\Auth\Google\GoogleVerification;
use App\Support\Auth\GoogleConfirmation;
use App\Support\Auth\GuardSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Google Sign-In for customers (`web` guard only; it never touches the admin guard or its session clock).
 * One registered callback serves four purposes (GoogleOAuthFlow): sign in, connect, confirm, and the admin's
 * configuration check. The purpose comes from the visitor's own session, never from the URL.
 */
class GoogleAuthController extends Controller
{
    /** A verified Google account waiting for the password of the existing account with the same email. */
    private const PENDING_KEY = 'google_pending_link';

    private const PENDING_TTL_SECONDS = 600;

    public function __construct(
        private readonly GoogleSignInConfig $config,
        private readonly GoogleOAuthFlow $flow,
        private readonly GoogleAccountService $accounts,
        private readonly GoogleVerification $verification,
    ) {}

    /** GET /auth/google/redirect */
    public function redirect(Request $request): RedirectResponse
    {
        try {
            $this->assertOffered($request);

            return $this->flow->start($request, GoogleOAuthFlow::LOGIN);
        } catch (GoogleSignInException $e) {
            return $this->failed($e, route('sign-in'));
        }
    }

    /** GET /auth/google/callback */
    public function callback(Request $request): RedirectResponse
    {
        try {
            $flow = $this->flow->claim($request);
        } catch (GoogleSignInException $e) {
            // Usually the Back button or a reload after signing in: nothing is wrong, so show no error.
            return Auth::guard(GuardSession::WEB)->check()
                ? redirect()->route('user-dashboard')
                : $this->failed($e, route('sign-in'));
        }

        return match ($flow['purpose']) {
            GoogleOAuthFlow::VERIFY => $this->verification->complete($request, $flow),
            GoogleOAuthFlow::CONNECT => $this->completeConnect($request, $flow),
            GoogleOAuthFlow::CONFIRM => $this->completeConfirm($request, $flow),
            default => $this->completeLogin($request, $flow),
        };
    }

    /** GET /auth/google/link: asks for the existing account's password. */
    public function showLink(Request $request): View|RedirectResponse
    {
        $pending = $this->pending($request);

        if (! $pending) {
            return $this->failed(new GoogleSignInException('link_expired'), route('sign-in'));
        }

        return view('auth.google-link', ['email' => $pending['email']]);
    }

    /** POST /auth/google/link: right password = the Google account is connected and the customer signed in. */
    public function link(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'string']]);
        $pending = $this->pending($request);

        try {
            if (! $pending) {
                throw new GoogleSignInException('link_expired');
            }

            $this->assertOffered($request);

            // The same counter as the normal login (LoginRequest::throttleKey), so this page is not a second way to
            // guess passwords.
            $throttleKey = Str::transliterate(Str::lower($pending['email']).'|'.$request->ip());

            if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
                $seconds = RateLimiter::availableIn($throttleKey);

                throw ValidationException::withMessages([
                    'password' => trans('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]),
                ]);
            }

            $identity = new GoogleIdentity($pending['subject'], $pending['email'], '');
            $user = $this->accounts->accountToConfirm($identity);

            if (! $user || $user->id !== $pending['user_id']) {
                throw new GoogleSignInException('link_expired');
            }

            if (! Hash::check($request->string('password')->value(), $user->password)) {
                RateLimiter::hit($throttleKey);

                throw ValidationException::withMessages(['password' => 'That password is not correct.']);
            }

            RateLimiter::clear($throttleKey);
            $this->accounts->link($user, $identity);
        } catch (GoogleSignInException $e) {
            $request->session()->forget(self::PENDING_KEY);

            return $this->failed($e, route('sign-in'));
        }

        return $this->signIn($request, $user)->with('success', 'Your Google account is connected. Next time you can sign in with Google.');
    }

    /** POST /account/google/connect (signed in, current password required). */
    public function connect(Request $request): RedirectResponse
    {
        $request->validateWithBag('googleAccount', ['current_password' => ['required', 'current_password:web']]);

        return $this->startFromAccount($request, GoogleOAuthFlow::CONNECT);
    }

    /** POST /account/google/confirm: for customers without a password, before they set one or delete the account. */
    public function confirm(Request $request): RedirectResponse
    {
        return $this->startFromAccount($request, GoogleOAuthFlow::CONFIRM);
    }

    /** DELETE /account/google. Needs a password, so nobody disconnects their only way to sign in. */
    public function disconnect(Request $request): RedirectResponse
    {
        if (! $request->user()->hasPassword()) {
            return redirect()->to($this->accountUrl())->with('error', 'Set a password first. Otherwise you could not sign in after disconnecting Google.');
        }

        $request->validateWithBag('googleAccount', ['current_password' => ['required', 'current_password:web']]);
        $this->accounts->unlink($request->user());

        return redirect()->to($this->accountUrl())->with('success', 'Your Google account is disconnected. Sign in with your email and password from now on.');
    }

    /** GET /auth/google/test-access (signed link from the admin page): shows the button in this browser only. */
    public function testAccess(Request $request): RedirectResponse
    {
        $request->session()->put(GoogleSignInConfig::PREVIEW_KEY, true);

        return redirect()->route(Auth::guard(GuardSession::WEB)->check() ? 'account-setting' : 'sign-in');
    }

    private function completeLogin(Request $request, array $flow): RedirectResponse
    {
        if (Auth::guard(GuardSession::WEB)->check()) {
            return redirect()->route('user-dashboard'); // signed in meanwhile, in another tab: keep that account
        }

        try {
            $this->assertOffered($request);
            $identity = $this->flow->identity($request, $flow);
            $this->assertEmailAllowed($identity);
            $user = $this->accounts->resolve($identity);
            $existing = $user ? null : $this->accounts->accountToConfirm($identity);

            if (! $user && ! $existing) {
                throw new GoogleSignInException('denied', 'account_not_resolved');
            }
        } catch (GoogleSignInException $e) {
            return $this->failed($e, route($e->reason === 'registration_disabled' ? 'create-account' : 'sign-in'));
        }

        if ($existing) {
            $request->session()->put(self::PENDING_KEY, [
                'subject' => $identity->subject,
                'email' => $identity->email,
                'user_id' => $existing->id,
                'at' => now()->getTimestamp(),
            ]);

            return redirect()->route('google.link');
        }

        return $this->signIn($request, $user);
    }

    private function completeConnect(Request $request, array $flow): RedirectResponse
    {
        return $this->completeFromAccount($request, $flow, function (User $user, GoogleIdentity $identity) {
            $this->assertEmailAllowed($identity);
            $this->accounts->link($user, $identity);

            return 'Your Google account is connected. You can now sign in with Google.';
        });
    }

    private function completeConfirm(Request $request, array $flow): RedirectResponse
    {
        return $this->completeFromAccount($request, $flow, function (User $user, GoogleIdentity $identity) use ($request) {
            $linked = $this->accounts->identityOf($user);

            if (! $linked || ! hash_equals($linked->provider_user_id, $identity->subject)) {
                throw new GoogleSignInException('wrong_account');
            }

            GoogleConfirmation::record($request, $user);

            return 'Thank you, we confirmed it is you. Please finish your change within 10 minutes.';
        });
    }

    private function startFromAccount(Request $request, string $purpose): RedirectResponse
    {
        try {
            $this->assertOffered($request);
            $this->accounts->assertMayUseGoogle($request->user()->fresh());

            return $this->flow->start($request, $purpose, (int) $request->user()->id);
        } catch (GoogleSignInException $e) {
            return $this->failed($e, $this->accountUrl());
        }
    }

    /** @param  \Closure(User, GoogleIdentity): string  $complete  returns the success message */
    private function completeFromAccount(Request $request, array $flow, \Closure $complete): RedirectResponse
    {
        $user = Auth::guard(GuardSession::WEB)->user()?->fresh();

        if (! $user || (int) $user->id !== $flow['user_id']) {
            return $this->failed(new GoogleSignInException('session_changed'), $user ? $this->accountUrl() : route('sign-in'));
        }

        try {
            $this->assertOffered($request);
            $message = $complete($user, $this->flow->identity($request, $flow));
        } catch (GoogleSignInException $e) {
            return $this->failed($e, $this->accountUrl());
        }

        return redirect()->to($this->accountUrl())->with('success', $message);
    }

    /** Same steps as the password login: merge the guest cart (Login event), new session id, back to where they were. */
    private function signIn(Request $request, User $user): RedirectResponse
    {
        $request->session()->forget(self::PENDING_KEY);
        $intended = GuardSession::safeStorefrontUrl($request, $request->session()->pull('url.intended'));

        Auth::guard(GuardSession::WEB)->login($user);
        $request->session()->regenerate();

        return redirect()->to($intended ?? route('user-dashboard'));
    }

    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::PENDING_KEY);

        return is_array($pending) && ($pending['at'] ?? 0) >= now()->getTimestamp() - self::PENDING_TTL_SECONDS ? $pending : null;
    }

    private function assertOffered(Request $request): void
    {
        if (! $this->config->isOfferedTo($request)) {
            throw new GoogleSignInException('disabled');
        }
    }

    private function assertEmailAllowed(GoogleIdentity $identity): void
    {
        if (! $this->config->allowsEmail($identity->email)) {
            throw new GoogleSignInException('disabled', 'not_a_tester');
        }
    }

    private function failed(GoogleSignInException $e, string $url): RedirectResponse
    {
        // The reason only: no email, code, state, token or Google response.
        if (! in_array($e->reason, ['cancelled', 'disabled'], true)) {
            Log::warning('google_sign_in.failed', ['reason' => $e->reason, 'provider_error' => $e->providerError]);
        }

        return redirect()->to($url)->with('error', $e->getMessage());
    }

    private function accountUrl(): string
    {
        return route('account-setting').'#google-account';
    }
}
