<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAdminAccess;
use App\Http\Middleware\EnsureAdminSessionIsFresh;
use App\Http\Middleware\MarkSessionEstablished;
use App\Http\Middleware\PreventAdminResponseCaching;
use App\Http\Middleware\RedirectToCanonicalHost;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Auth\SessionExpiryResponder;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'superadmin' => EnsureAdminAccess::class,
            'admin.session' => EnsureAdminSessionIsFresh::class,
            'no-admin-cache' => PreventAdminResponseCaching::class,
            'no-store' => PreventAdminResponseCaching::class,
        ]);

        // www.<canonical host> → https://<canonical host> before anything else (no session is started for it).
        $middleware->prepend(RedirectToCanonicalHost::class);
        $middleware->append(SecurityHeaders::class);

        // After CSRF validation (appended to the web group): marks live sessions (see SessionExpiryResponder), signs
        // out deactivated accounts, and ends other sessions of a user whose password changed (storefront sign-in;
        // the admin route group runs AuthenticateSession again for the admin sign-in).
        $middleware->web(append: [
            MarkSessionEstablished::class,
            EnsureAccountIsActive::class,
            AuthenticateSession::class,
        ]);

        // Admin routes redirect to the admin login, not the storefront's
        // sign-in page; everything else keeps the existing behavior.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('admin*')
            ? route('admin.login')
            : route('sign-in'));

        // Only reached by `guest:admin` (admin login page, admin signed in) or `guest` (storefront pages, customer
        // signed in), so each goes to its own home.
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('admin*')
            ? route('admin.dashboard')
            : route('user-dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Expired sessions: friendly redirects / JSON instead of "419 Page Expired" and "Unauthenticated.".
        $exceptions->render(fn (HttpException $e, Request $request) => SessionExpiryResponder::csrf($e, $request));
        $exceptions->render(fn (AuthenticationException $e, Request $request) => SessionExpiryResponder::unauthenticated($e, $request));
    })->create();
