<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\Auth\GuardSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Storefront (`web`) and admin panel (`admin`) sign-ins share the session cookie but are separate (2026-12-04):
 * one never grants, extends or ends the other. All sign-ins here go through the real login forms.
 */
class GuardIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function superadmin(array $overrides = []): User
    {
        return User::factory()->create(array_merge(['role' => 'superadmin', 'status' => 'active'], $overrides));
    }

    private function customer(array $overrides = []): User
    {
        return User::factory()->create(array_merge(['role' => 'customer', 'status' => 'active'], $overrides));
    }

    private function adminLogin(User $admin): void
    {
        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect('/admin/dashboard');
    }

    private function storefrontLogin(User $user, bool $remember = false)
    {
        return $this->post('/login', ['email' => $user->email, 'password' => 'password'] + ($remember ? ['remember' => '1'] : []));
    }

    /** Production loads the signed-in user afresh on every request; the test app keeps it between requests. */
    private function nextRequest(): void
    {
        Auth::forgetGuards();
    }

    private function forgetBrowserState(): void
    {
        // A new visit: no signed-in guard objects, no session.
        Auth::forgetGuards();
        $this->flushSession();
    }

    public function test_a_superadmin_signed_in_on_the_storefront_is_not_signed_in_to_the_admin_panel(): void
    {
        $admin = $this->superadmin();

        $this->storefrontLogin($admin)->assertRedirect(route('user-dashboard', absolute: false));

        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
        $this->assertGuest('admin');
        $this->assertAuthenticatedAs($admin, 'web');
    }

    public function test_storefront_logout_keeps_the_admin_signed_in(): void
    {
        $admin = $this->superadmin();
        $customer = $this->customer();
        $this->adminLogin($admin);
        $this->storefrontLogin($customer);
        $idBefore = $this->app['session']->getId();

        $this->post('/logout')->assertRedirect('/');

        $this->assertGuest('web');
        $this->assertNotSame($idBefore, $this->app['session']->getId(), 'Logging out gives the session a new id.');
        $this->get('/admin/dashboard')->assertOk();
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_admin_logout_keeps_the_customer_signed_in(): void
    {
        $admin = $this->superadmin();
        $customer = $this->customer();
        $this->adminLogin($admin);
        $this->storefrontLogin($customer);

        $this->post('/admin/logout')->assertRedirect('/admin/login');

        $this->assertGuest('admin');
        $this->get('/user-dashboard')->assertOk();
        $this->assertAuthenticatedAs($customer, 'web');
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
    }

    public function test_logout_without_another_sign_in_clears_the_whole_session(): void
    {
        $customer = $this->customer();
        $this->storefrontLogin($customer);
        $this->app['session']->put('coupon_marker', 'x');

        $this->post('/logout');

        $this->assertFalse($this->app['session']->has('coupon_marker'));
        $this->assertFalse($this->app['session']->has(GuardSession::ADMIN_CLOCK_KEY));
    }

    public function test_sign_in_gives_the_session_a_new_id(): void
    {
        $this->get('/sign-in');
        $before = $this->app['session']->getId();
        $this->storefrontLogin($this->customer());
        $afterCustomer = $this->app['session']->getId();
        $this->adminLogin($this->superadmin());

        $this->assertNotSame($before, $afterCustomer);
        $this->assertNotSame($afterCustomer, $this->app['session']->getId());
    }

    public function test_customer_remember_me_restores_the_storefront_only_and_lasts_30_days(): void
    {
        $admin = $this->superadmin();
        $response = $this->storefrontLogin($admin, remember: true);

        $recaller = collect($response->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_'));
        $this->assertNotNull($recaller, 'A remember-me cookie is issued for the storefront.');
        $this->assertEqualsWithDelta(now()->addMinutes(43200)->getTimestamp(), $recaller->getExpiresTime(), 5);

        // Session gone (expired), only the remember-me cookie is left.
        $this->forgetBrowserState();
        $this->withUnencryptedCookie($recaller->getName(), $recaller->getValue());

        $this->get('/user-dashboard')->assertOk();
        $this->assertAuthenticatedAs($admin, 'web');
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
        $this->assertGuest('admin');
    }

    public function test_resetting_remember_tokens_ends_existing_remember_me_cookies(): void
    {
        $customer = $this->customer();
        $response = $this->storefrontLogin($customer, remember: true);
        $recaller = collect($response->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_'));

        $this->artisan('auth:reset-remember-tokens')->assertSuccessful();
        $this->assertNotNull($customer->fresh()->remember_token, 'Dry run changes nothing.');
        $this->artisan('auth:reset-remember-tokens', ['--force' => true])->assertSuccessful();
        $this->assertNull($customer->fresh()->remember_token);

        $this->forgetBrowserState();
        $this->withUnencryptedCookie($recaller->getName(), $recaller->getValue());
        $this->get('/user-dashboard')->assertRedirect(route('sign-in'));
    }

    public function test_an_inactive_customer_cannot_sign_in(): void
    {
        $customer = $this->customer(['status' => 'inactive']);

        $this->storefrontLogin($customer)->assertSessionHasErrors(['email' => 'Your account is inactive. Please contact support for help.']);
        $this->assertGuest('web');
    }

    public function test_wrong_password_for_an_inactive_account_does_not_reveal_its_status(): void
    {
        $customer = $this->customer(['status' => 'inactive']);

        $this->post('/login', ['email' => $customer->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);
    }

    public function test_a_customer_deactivated_while_signed_in_is_signed_out_on_the_next_request(): void
    {
        $customer = $this->customer();
        $this->storefrontLogin($customer);
        $this->get('/user-dashboard')->assertOk();

        $customer->forceFill(['status' => 'inactive'])->save();
        $this->nextRequest();

        $this->get('/user-dashboard')->assertRedirect(route('sign-in'))->assertSessionHas('error');
        $this->assertGuest('web');
    }

    public function test_an_inactive_or_demoted_admin_loses_admin_access(): void
    {
        $admin = $this->superadmin();
        $this->adminLogin($admin);

        $admin->forceFill(['status' => 'inactive'])->save();
        $this->nextRequest();
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
        $this->assertGuest('admin');

        $admin->forceFill(['status' => 'active'])->save();
        $this->adminLogin($admin);
        $admin->forceFill(['role' => 'customer'])->save();
        $this->nextRequest();
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
        $this->assertGuest('admin');

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'You do not have access to the admin panel.']);
    }

    public function test_a_password_change_elsewhere_signs_out_this_session(): void
    {
        $customer = $this->customer();
        $this->storefrontLogin($customer);
        $this->get('/user-dashboard')->assertOk();

        // Changed on another device (or reset by email).
        $customer->forceFill(['password' => Hash::make('a-new-password-123')])->save();
        $this->nextRequest();

        $this->get('/user-dashboard')->assertRedirect(route('sign-in'));
        $this->assertGuest('web');
    }

    public function test_changing_your_own_password_keeps_this_session_signed_in(): void
    {
        $customer = $this->customer();
        $this->storefrontLogin($customer);
        $this->get('/user-dashboard')->assertOk();

        $this->put('/password', [
            'current_password' => 'password',
            'password' => 'A-new-Passw0rd!',
            'password_confirmation' => 'A-new-Passw0rd!',
        ])->assertSessionHasNoErrors();

        $this->get('/user-dashboard')->assertOk();
        $this->assertAuthenticatedAs($customer, 'web');
    }

    public function test_a_password_change_ends_the_admin_session_elsewhere(): void
    {
        $admin = $this->superadmin();
        $this->adminLogin($admin);
        $this->get('/admin/dashboard')->assertOk();

        $admin->forceFill(['password' => Hash::make('another-password-123')])->save();
        $this->nextRequest();

        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
        $this->assertGuest('admin');
    }

    public function test_signing_in_on_another_device_does_not_sign_out_this_one(): void
    {
        $customer = $this->customer();
        $this->storefrontLogin($customer);
        $session = $this->app['session']->all();

        // Device 2.
        $this->forgetBrowserState();
        $this->storefrontLogin($customer);

        // Back to device 1's session.
        Auth::forgetGuards();
        $this->flushSession();
        $this->withSession($session);
        $this->get('/user-dashboard')->assertOk();
    }

    public function test_signed_in_pages_are_not_kept_in_the_browser_cache(): void
    {
        $this->storefrontLogin($this->customer());

        $this->assertStringContainsString('no-store', $this->get('/user-dashboard')->headers->get('Cache-Control'));
    }
}
