<?php

namespace App\Support\Auth;

use App\Http\Middleware\MarkSessionEstablished;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Plain-language responses for an expired session (419 CSRF failure, 401 unauthenticated) instead of Laravel's
 * stock "419 Page Expired" page and the raw "CSRF token mismatch." / "Unauthenticated." JSON. CSRF protection itself
 * is unchanged: the rejected request has had no effect, and the visitor is asked to sign in or try again.
 *
 *  - Form posts: back to the page (with what they typed, except passwords), or to the right sign-in page when the
 *    action needs a sign-in that is gone, returning to the page afterwards.
 *  - fetch/XHR: JSON with a readable message, the session's current CSRF token (so cart.js / wishlist.js can retry
 *    once) and, when a sign-in is needed, login_url.
 *  - Razorpay "verify" posts: never shown as a failure. The customer is sent to the order's payment page, which
 *    asks Razorpay server-side before offering to pay again; the webhook settles the payment independently.
 */
final class SessionExpiryResponder
{
    public static function csrf(HttpExceptionInterface $e, Request $request): ?Response
    {
        if ($e->getStatusCode() !== 419 || ! $e->getPrevious() instanceof TokenMismatchException || ! $request->hasSession()) {
            return null;
        }

        // MarkSessionEstablished runs after CSRF validation, so a session without its marker was started by this
        // request: the visitor's old session had expired (or was cleared). With the marker, the session is alive
        // and the page's token was simply out of date, e.g. after signing in or out in another tab.
        $expired = ! $request->session()->has(MarkSessionEstablished::KEY);
        $isAdmin = self::isAdminRequest($request);
        $guard = $isAdmin ? GuardSession::ADMIN : GuardSession::WEB;
        $signedIn = Auth::guard($guard)->check();
        $needsSignIn = ! $signedIn && self::routeNeedsSignIn($request, $guard);

        $message = $expired
            ? 'Your session expired after a period of inactivity.'
            : 'This page was out of date (for example, you signed in or out in another tab).';
        $message .= $needsSignIn ? ' Please sign in again.' : ' Please try again.';

        if ($request->routeIs('orders.pay.verify')) {
            return self::paymentVerification($request, $signedIn);
        }

        $loginUrl = $isAdmin ? route('admin.login') : route('sign-in');
        $returnTo = self::samePageUrl($request);

        if ($needsSignIn) {
            self::rememberIntended($request, $isAdmin, $returnTo);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'session_expired' => $expired,
                'csrf_token' => $request->session()->token(),
                'login_url' => $needsSignIn ? $loginUrl : null,
            ], 419);
        }

        if ($needsSignIn) {
            return redirect()->to($loginUrl)->with('error', $message);
        }

        return redirect()->to($returnTo ?? ($isAdmin ? route('admin.dashboard') : url('/')))
            ->withInput($request->except(['password', 'password_confirmation', 'current_password', '_token', '_method']))
            ->with('error', $message);
    }

    /** JSON 401s get a readable message and where to sign in; page requests keep Laravel's redirect to sign-in. */
    public static function unauthenticated(AuthenticationException $e, Request $request): ?Response
    {
        $isAdmin = self::isAdminRequest($request);
        $loginUrl = $isAdmin ? route('admin.login') : route('sign-in');

        if ($request->expectsJson()) {
            if ($request->hasSession()) {
                self::rememberIntended($request, $isAdmin, self::samePageUrl($request));
            }

            return response()->json([
                'message' => $isAdmin ? 'Please sign in to the admin panel to continue.' : 'Please sign in to continue.',
                'login_url' => $loginUrl,
            ], 401);
        }

        if ($isAdmin && $request->hasSession()) {
            // The admin login returns here afterwards; the storefront's url.intended is left alone.
            if ($request->isMethod('GET')) {
                $request->session()->put(GuardSession::ADMIN_INTENDED_KEY, $request->fullUrl());
            }

            return redirect()->to($loginUrl);
        }

        return null; // storefront pages: Laravel's own redirect()->guest() to /sign-in, unchanged
    }

    private static function paymentVerification(Request $request, bool $signedIn): Response
    {
        $order = $request->route('order');
        $orderId = is_object($order) ? $order->getRouteKey() : $order;
        $payPage = route('orders.pay', ['order' => $orderId, 'confirming' => 1]);

        if ($signedIn) {
            return redirect()->to($payPage);
        }

        $request->session()->put('url.intended', $payPage);

        return redirect()->route('sign-in')->with('error', 'Your session expired while we were confirming your payment. Please sign in to see your order. Please do not pay again: if money was deducted, the order will show as paid shortly.');
    }

    private static function isAdminRequest(Request $request): bool
    {
        return $request->is('admin') || $request->is('admin/*');
    }

    /** True when the matched route requires a sign-in on this guard (`auth`, `auth:web`, `auth:admin`). */
    private static function routeNeedsSignIn(Request $request, string $guard): bool
    {
        foreach ($request->route()?->gatherMiddleware() ?? [] as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            if ($middleware === 'auth' && $guard === GuardSession::WEB) {
                return true;
            }

            if (str_starts_with($middleware, 'auth:') && in_array($guard, explode(',', substr($middleware, 5)), true)) {
                return true;
            }
        }

        return false;
    }

    /** The page the request came from, only when it is a page on this site. */
    private static function samePageUrl(Request $request): ?string
    {
        $referer = $request->headers->get('referer');

        if (! is_string($referer) || $referer === '') {
            return null;
        }

        $parts = parse_url($referer);

        if ($parts === false || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || ($parts['host'] ?? null) !== $request->getHost()) {
            return null;
        }

        return $referer;
    }

    private static function rememberIntended(Request $request, bool $isAdmin, ?string $url): void
    {
        if ($url === null) {
            return;
        }

        if ($isAdmin) {
            if ($safe = GuardSession::safeAdminUrl($request, $url)) {
                $request->session()->put(GuardSession::ADMIN_INTENDED_KEY, $safe);
            }

            return;
        }

        $path = (string) parse_url($url, PHP_URL_PATH);

        // Never send a customer "back" to a sign-in/registration page or into the admin panel.
        if (! preg_match('#/(sign-in|create-account|login|register|admin)(/|$)#', $path)) {
            $request->session()->put('url.intended', $url);
        }
    }
}
