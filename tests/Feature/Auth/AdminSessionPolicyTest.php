<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\Auth\GuardSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Admin session policy (2026-12-04): admins are signed out after 120 idle minutes and 12 hours after signing in,
 * only a real admin sign-in starts that clock, and there is no admin "remember me". The clock is started by actually
 * posting the admin login form here (not by the TestCase actingAs shortcut).
 */
class AdminSessionPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function superadmin(array $overrides = []): User
    {
        return User::factory()->create(array_merge(['role' => 'superadmin', 'status' => 'active'], $overrides));
    }

    private function signInToAdmin(User $admin, array $extra = []): void
    {
        $this->post('/admin/login', array_merge(['email' => $admin->email, 'password' => 'password'], $extra))
            ->assertRedirect('/admin/dashboard');
    }

    public function test_configured_limits_are_120_idle_minutes_and_12_hours(): void
    {
        $this->assertSame(120, config('auth.admin_session.idle_minutes'));
        $this->assertSame(720, config('auth.admin_session.absolute_minutes'));
    }

    public function test_admin_stays_signed_in_at_119_and_120_idle_minutes_and_is_signed_out_at_121(): void
    {
        $admin = $this->superadmin();
        $this->signInToAdmin($admin);

        $this->travel(119)->minutes();
        $this->get('/admin/dashboard')->assertOk();

        $this->travel(120)->minutes();   // exactly 120 minutes since the last admin page view
        $this->get('/admin/dashboard')->assertOk();

        $this->travel(121)->minutes();
        $this->get('/admin/dashboard')
            ->assertRedirect('/admin/login')
            ->assertSessionHas('error', 'You were signed out of the admin panel after 120 minutes of inactivity. Please sign in again.');
        $this->assertGuest('admin');
    }

    public function test_an_active_admin_is_signed_out_12_hours_after_signing_in(): void
    {
        $admin = $this->superadmin();
        $this->signInToAdmin($admin);

        for ($i = 0; $i < 7; $i++) {   // active every 100 minutes: 700 minutes
            $this->travel(100)->minutes();
            $this->get('/admin/dashboard')->assertOk();
        }

        $this->travel(20)->minutes();   // exactly 12 hours
        $this->get('/admin/dashboard')->assertOk();

        $this->travel(1)->minutes();
        $this->get('/admin/dashboard')
            ->assertRedirect('/admin/login')
            ->assertSessionHas('error', 'For security, admin sessions end 12 hours after signing in. Please sign in again.');
        $this->assertGuest('admin');
    }

    public function test_signing_in_again_restarts_the_clock(): void
    {
        $admin = $this->superadmin();
        $this->signInToAdmin($admin);
        $this->travel(121)->minutes();
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');

        $this->signInToAdmin($admin);
        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_storefront_activity_does_not_extend_the_admin_idle_timer(): void
    {
        $admin = $this->superadmin();
        $this->signInToAdmin($admin);

        $this->travel(60)->minutes();
        $this->get('/')->assertOk();
        $this->get('/shop')->assertOk();

        $this->travel(61)->minutes();   // 121 minutes since the last admin request
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
    }

    public function test_background_requests_do_not_extend_the_admin_idle_timer(): void
    {
        $admin = $this->superadmin();
        $this->signInToAdmin($admin);

        for ($i = 0; $i < 4; $i++) {   // a polling tab: a fetch every 30 minutes for 2 hours
            $this->travel(30)->minutes();
            $this->getJson('/admin/dashboard', ['X-Requested-With' => 'XMLHttpRequest']);
        }
        $this->travel(1)->minutes();
        $this->get('/admin/dashboard', ['Sec-Purpose' => 'prefetch'])->assertRedirect('/admin/login');
        $this->assertGuest('admin');
    }

    public function test_an_expired_ajax_request_gets_json_with_the_login_url(): void
    {
        $admin = $this->superadmin();
        $this->signInToAdmin($admin);
        $this->travel(121)->minutes();

        $this->getJson('/admin/dashboard')
            ->assertStatus(401)
            ->assertJson(['session_expired' => true, 'login_url' => route('admin.login')]);
    }

    public function test_admin_returns_to_the_page_they_were_on_after_signing_in_again(): void
    {
        $admin = $this->superadmin();
        $this->signInToAdmin($admin);
        $this->travel(121)->minutes();

        $this->get('/admin/sales/orders?status=pending')->assertRedirect('/admin/login');

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(url('/admin/sales/orders?status=pending'));
    }

    public function test_admin_return_url_must_be_an_admin_page_on_this_site(): void
    {
        $admin = $this->superadmin();

        $this->withSession([GuardSession::ADMIN_INTENDED_KEY => 'https://evil.example/admin/x'])
            ->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect('/admin/dashboard');

        $this->post('/admin/logout');
        $this->withSession([GuardSession::ADMIN_INTENDED_KEY => url('/user-dashboard')])
            ->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect('/admin/dashboard');
    }

    public function test_admin_remember_me_is_ignored_and_no_remember_cookie_is_issued(): void
    {
        $admin = $this->superadmin();
        $tokenBefore = $admin->remember_token;

        $response = $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password', 'remember' => 'on']);

        $response->assertRedirect('/admin/dashboard');
        foreach ($response->headers->getCookies() as $cookie) {
            $this->assertStringStartsNotWith('remember_', $cookie->getName());
        }
        $this->assertSame($tokenBefore, $admin->fresh()->remember_token);
        $this->get('/admin/login')->assertDontSee('Remember me');
    }

    public function test_a_signed_in_admin_without_a_valid_clock_must_sign_in_again(): void
    {
        $admin = $this->superadmin();
        $this->signInToAdmin($admin);

        // Clock removed, or belonging to another account: never treated as "fresh".
        $this->app['session']->forget(GuardSession::ADMIN_CLOCK_KEY);
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');

        $this->signInToAdmin($admin);
        $clock = $this->app['session']->get(GuardSession::ADMIN_CLOCK_KEY);
        $this->app['session']->put(GuardSession::ADMIN_CLOCK_KEY, ['user_id' => $admin->id + 1] + $clock);
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
    }

    public function test_storefront_sign_in_does_not_reset_the_admin_clock(): void
    {
        $admin = $this->superadmin();
        $customer = User::factory()->create(['role' => 'customer']);
        $this->signInToAdmin($admin);
        $signedInAt = $this->app['session']->get(GuardSession::ADMIN_CLOCK_KEY)['authenticated_at'];

        $this->travel(100)->minutes();
        $this->post('/login', ['email' => $customer->email, 'password' => 'password']);

        $this->assertSame($signedInAt, $this->app['session']->get(GuardSession::ADMIN_CLOCK_KEY)['authenticated_at']);
    }

    public function test_every_protected_admin_route_enforces_admin_sign_in_and_session_limits(): void
    {
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();

            if (! ($uri === 'admin' || str_starts_with($uri, 'admin/'))) {
                continue;
            }

            $middleware = $route->gatherMiddleware();

            if (in_array($uri, ['admin/login', 'admin/logout'], true)) {
                $this->assertTrue(
                    in_array('guest:admin', $middleware, true) || in_array('auth:admin', $middleware, true),
                    "{$uri} must use the admin guard"
                );

                continue;
            }

            foreach (['auth:admin', 'admin.session', 'superadmin', 'auth.session', 'no-admin-cache'] as $required) {
                $this->assertContains($required, $middleware, "{$route->methods()[0]} {$uri} is missing {$required}");
            }
            $checked++;
        }

        $this->assertGreaterThan(100, $checked);
    }
}
