<?php

namespace Tests;

use App\Support\Auth\GuardSession;
use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    private string $configuredDefaultGuard = 'web';

    /**
     * The tests empty their database. A cached configuration (`php artisan config:cache`) makes Laravel ignore the
     * database named in phpunit.xml and use the one in .env, so stop before anything is touched.
     */
    public function createApplication()
    {
        $app = parent::createApplication();
        $database = (string) $app['config']->get('database.connections.'.$app['config']->get('database.default').'.database');

        if ($database !== ':memory:' && ! str_contains(basename($database), '_test')) {
            fwrite(STDERR, "\nStopped: the tests would empty the database \"{$database}\". Run: php artisan config:clear\n");
            exit(1);
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->configuredDefaultGuard = (string) config('auth.defaults.guard');
    }

    /**
     * The admin panel has its own `admin` guard (GuardSession). Hundreds of existing tests say
     * `actingAs($superadmin)` to mean "a signed-in admin", so without a guard argument a superadmin is signed in to
     * both guards, with a fresh admin clock, exactly as a real admin sign-in leaves them. Tests about guard isolation
     * pass the guard explicitly: actingAs($user, 'web') signs in to the storefront only; actingAsAdmin($user) signs
     * in to the admin panel only.
     */
    public function actingAs(UserContract $user, $guard = null)
    {
        // A real sign-in starts without the previous user's password-change check (AuthenticateSession); switching
        // users mid-test must too, or the new user would be signed out as if their password had changed.
        $this->app['session']->forget('password_hash_'.($guard ?? $this->configuredDefaultGuard));

        // A previous request to an admin route left `admin` as the default guard (see call() below).
        $this->app['auth']->shouldUse($this->configuredDefaultGuard);

        parent::actingAs($user, $guard);

        if ($guard === null && in_array($user->role ?? null, ['superadmin', 'staff'], true)) {
            $this->actingAsAdmin($user);
        }

        return $this;
    }

    /** Signs in to the admin panel with a freshly started admin clock, as AdminAuthController::store does. */
    protected function actingAsAdmin(UserContract $user): static
    {
        $this->app['session']->forget('password_hash_'.GuardSession::ADMIN);
        $this->app['auth']->guard(GuardSession::ADMIN)->setUser($user);

        $now = now()->getTimestamp();

        return $this->withSession([GuardSession::ADMIN_CLOCK_KEY => [
            'user_id' => $user->getAuthIdentifier(),
            'authenticated_at' => $now,
            'last_activity_at' => $now,
        ]]);
    }

    /**
     * Each real request starts with the configured default guard; `auth:admin` switches it to `admin` for that
     * request only. The test application lives across requests, so reset it the same way before each one.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->shouldUse($this->configuredDefaultGuard);

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
