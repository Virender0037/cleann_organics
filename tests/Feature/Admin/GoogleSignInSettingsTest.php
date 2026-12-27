<?php

namespace Tests\Feature\Admin;

use App\Models\AuthProviderAudit;
use App\Models\AuthProviderSetting;
use App\Models\SocialIdentity;
use App\Models\User;
use App\Support\Auth\GuardSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\EnforcesCsrf;
use Tests\Concerns\FakesGoogle;
use Tests\TestCase;

/** Admin → Settings → Authentication → Google Sign-In (2026-12-19). Google is MOCKED (FakesGoogle). */
class GoogleSignInSettingsTest extends TestCase
{
    use EnforcesCsrf, FakesGoogle, RefreshDatabase;

    private const URL = '/admin/settings/authentication/google';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.google.enabled' => false, 'services.google.client_id' => null, 'services.google.client_secret' => null, 'services.google.redirect' => null]);
        $this->admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active'])->fresh();
        $this->actingAsAdmin($this->admin);
    }

    private function settings(): AuthProviderSetting
    {
        return AuthProviderSetting::query()->where('provider', 'google')->firstOrFail();
    }

    private function send(string $action = '', array $data = [])
    {
        $data += ['revision' => (int) AuthProviderSetting::query()->value('revision')];

        return $action === '' ? $this->put(self::URL, $data) : $this->post(self::URL.'/'.$action, $data);
    }

    private function saveCredentials()
    {
        return $this->send('', ['client_id' => self::CLIENT_ID, 'client_secret' => self::CLIENT_SECRET, 'current_password' => 'password']);
    }

    private function verify(array $claims = [])
    {
        $params = $this->paramsOf($this->send('verify'));
        $this->googleReturns($params, $claims);

        return $this->callbackWith(['state' => $params['state'], 'code' => 'c']);
    }

    public function test_page_is_for_superadmins_only(): void
    {
        $this->get(self::URL)->assertOk()->assertSee('Google Sign-In');
        $this->app['session']->flush();
        Auth::guard('admin')->logout();

        $this->get(self::URL)->assertRedirect(route('admin.login'));
        $customer = User::factory()->create(['role' => 'customer', 'status' => 'active'])->fresh();

        foreach (['', 'enable', 'disable', 'registration', 'access', 'verify'] as $action) {
            $this->actingAs($customer, 'web');
            $this->send($action, ['allow' => 1, 'mode' => 'everyone', 'client_secret' => self::CLIENT_SECRET])->assertRedirect(route('admin.login'));
        }

        $this->assertSame(0, AuthProviderSetting::count());
    }

    public function test_off_by_default_with_honest_status(): void
    {
        $this->get(self::URL)->assertOk()->assertSee('OFF')->assertSee('Not verified yet')->assertDontSee('Connection successful')
            ->assertSee(route('google.callback'));
    }

    public function test_saving_encrypts_masks_and_audits_without_the_secret(): void
    {
        $this->saveCredentials()->assertRedirect(self::URL)->assertSessionHas('success');

        $raw = DB::table('auth_provider_settings')->first();
        $this->assertStringNotContainsString(self::CLIENT_SECRET, json_encode($raw));
        $this->assertSame(self::CLIENT_SECRET, $this->settings()->client_secret);
        $this->assertArrayNotHasKey('client_secret', $this->settings()->toArray());
        $this->assertFalse($this->settings()->enabled);
        $this->assertSame($this->admin->id, $this->settings()->updated_by);

        $this->get(self::URL)->assertOk()->assertDontSee(self::CLIENT_SECRET)->assertDontSee(self::CLIENT_ID)
            ->assertSee('1234••••2345.apps.googleusercontent.com')->assertSee('leave blank to keep')->assertSee('Not verified yet');

        $audit = AuthProviderAudit::sole();
        $this->assertSame('configuration_saved', $audit->action);
        $this->assertStringNotContainsString(self::CLIENT_SECRET, json_encode($audit));
        $this->assertStringNotContainsString(self::CLIENT_ID, json_encode($audit));
    }

    public function test_failed_save_never_flashes_the_secret_back(): void
    {
        $this->from(self::URL)->send('', ['client_id' => 'bad', 'client_secret' => self::CLIENT_SECRET, 'current_password' => 'password'])->assertSessionHasErrors('client_id');
        $this->get(self::URL)->assertDontSee(self::CLIENT_SECRET);
        $this->assertStringNotContainsString(self::CLIENT_SECRET, json_encode(session()->all()));
    }

    public function test_credentials_need_the_admin_password(): void
    {
        $this->send('', ['client_id' => self::CLIENT_ID, 'client_secret' => self::CLIENT_SECRET])->assertSessionHasErrors('current_password');
        $this->send('', ['client_id' => self::CLIENT_ID, 'client_secret' => self::CLIENT_SECRET, 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertSame(0, AuthProviderSetting::count());
    }

    public function test_blank_secret_keeps_the_saved_one(): void
    {
        $this->saveCredentials();
        $this->send('', ['client_id' => '', 'client_secret' => '', 'tester_emails' => "A@gmail.com\nb@gmail.com, a@gmail.com"])->assertSessionHasNoErrors();

        $this->assertSame(self::CLIENT_SECRET, $this->settings()->client_secret);
        $this->assertSame(['a@gmail.com', 'b@gmail.com'], $this->settings()->tester_emails);
        $this->assertStringNotContainsString('gmail', json_encode(AuthProviderAudit::latest('id')->first()->details));
        $this->send('', ['tester_emails' => 'nope'])->assertSessionHasErrors('tester_emails');
    }

    public function test_a_new_client_id_needs_its_own_secret(): void
    {
        $this->saveCredentials();
        $other = '999999999999-zyxwvutsrqponmlkjihgfedcba543210.apps.googleusercontent.com';
        $this->send('', ['client_id' => $other, 'current_password' => 'password'])->assertSessionHasErrors('client_secret');
        $this->assertSame(self::CLIENT_ID, $this->settings()->client_id);
    }

    public function test_cannot_enable_without_both_credentials(): void
    {
        $this->send('enable', ['current_password' => 'password'])->assertSessionHasErrors('revision');
        $this->send('', ['client_id' => self::CLIENT_ID, 'current_password' => 'password'])->assertSessionHasNoErrors(); // secret missing
        $this->send('enable', ['current_password' => 'password'])->assertSessionHasErrors('revision');
        $this->assertFalse($this->settings()->enabled);
        $this->send('verify')->assertRedirect(self::URL)->assertSessionHas('error');
    }

    public function test_switches_apply_at_once_without_clearing_caches(): void
    {
        $this->saveCredentials();
        $this->send('enable')->assertSessionHasErrors('current_password');
        $this->send('enable', ['current_password' => 'password'])->assertSessionHas('success');
        $this->get('/sign-in')->assertDontSee('google-btn'); // testers only

        $this->verify()->assertSessionHas('success');
        $this->send('access', ['mode' => 'everyone', 'current_password' => 'password'])->assertSessionHas('success');
        $this->get('/sign-in')->assertSee('google-btn');

        $this->send('registration', ['allow' => 0])->assertSessionHas('success');
        $this->assertFalse($this->settings()->allow_registration);
        $this->send('registration', ['allow' => 1]);
        $this->assertTrue($this->settings()->allow_registration);

        $this->send('disable')->assertSessionHas('success');
        $this->get('/sign-in')->assertDontSee('google-btn');
        $this->assertSame(['configuration_saved', 'enabled', 'configuration_verified', 'access_changed', 'registration_disabled', 'registration_enabled', 'disabled'], AuthProviderAudit::orderBy('id')->pluck('action')->all());
    }

    public function test_verification_records_a_real_round_trip_and_signs_nobody_in(): void
    {
        $this->saveCredentials();
        $clock = session(GuardSession::ADMIN_CLOCK_KEY);
        $updatedAt = $this->settings()->updated_at;
        $this->travel(5)->minutes();

        $this->verify()->assertRedirect(self::URL)->assertSessionHas('success');

        $this->assertSame('verified', $this->settings()->verification_status);
        $this->assertNotNull($this->settings()->last_verified_at);
        $this->assertEquals($updatedAt, $this->settings()->updated_at);
        $this->assertGuest('web');
        $this->assertSame([1, 0], [User::count(), SocialIdentity::count()]);
        $this->assertSame($clock['authenticated_at'], session(GuardSession::ADMIN_CLOCK_KEY)['authenticated_at']);
    }

    public function test_failed_verification_explains_the_cause(): void
    {
        $this->saveCredentials();
        $params = $this->paramsOf($this->send('verify'));
        $this->googleFails(401, ['error' => 'invalid_client']);
        $this->callbackWith(['state' => $params['state'], 'code' => 'c'])->assertRedirect(self::URL);

        $this->assertSame('failed', $this->settings()->verification_status);
        $this->get(self::URL)->assertOk()->assertSee('Google rejected the Client ID or Client Secret');
        $this->send('access', ['mode' => 'everyone', 'current_password' => 'password'])->assertSessionHasErrors('revision');
    }

    public function test_verification_of_replaced_credentials_is_ignored(): void
    {
        $this->saveCredentials();
        $params = $this->paramsOf($this->send('verify'));
        $this->fakeTokenEndpoint(function () {
            AuthProviderSetting::query()->increment('revision'); // another admin saves while Google answers

            return Http::response(['error' => 'invalid_client'], 401);
        });
        $this->callbackWith(['state' => $params['state'], 'code' => 'c'])->assertRedirect(self::URL);

        Http::assertSentCount(1);
        $this->assertNull($this->settings()->verification_status);
        $this->assertSame(['configuration_saved'], AuthProviderAudit::pluck('action')->all());
    }

    public function test_verification_needs_the_same_admin(): void
    {
        $this->saveCredentials();
        $params = $this->paramsOf($this->send('verify'));
        Auth::guard('admin')->logout();
        $this->callbackWith(['state' => $params['state'], 'code' => 'c'])->assertRedirect(route('admin.login'));
        $this->assertNull($this->settings()->verification_status);
        Http::assertNothingSent();
    }

    public function test_replacing_the_secret_needs_a_new_verification_before_everyone(): void
    {
        $this->enableGoogle(['verification_status' => 'verified']);
        $this->send('', ['client_secret' => 'GOCSPX-another-secret', 'current_password' => 'password'])->assertSessionHas('success');

        $this->assertNull($this->settings()->verification_status);
        $this->assertSame('testers', $this->settings()->access_mode);
        $this->get('/sign-in')->assertDontSee('google-btn');
    }

    public function test_stale_page_cannot_overwrite_newer_settings(): void
    {
        $this->saveCredentials();
        $this->send('enable', ['current_password' => 'password', 'revision' => 0])->assertSessionHasErrors('revision');
        $this->assertFalse($this->settings()->enabled);
    }

    public function test_unreadable_secret_is_reported_as_missing_and_can_be_replaced(): void
    {
        $this->enableGoogle();
        DB::table('auth_provider_settings')->update(['client_secret' => 'encrypted-with-an-old-app-key']);

        $this->get(self::URL)->assertOk()->assertSee('Missing');
        $this->get('/sign-in')->assertOk()->assertDontSee('google-btn');
        $this->send('disable')->assertSessionHas('success');
        $this->send('', ['client_secret' => self::CLIENT_SECRET, 'current_password' => 'password'])->assertSessionHas('success');
        $this->assertSame(self::CLIENT_SECRET, $this->settings()->client_secret);
    }

    public function test_first_save_takes_over_environment_values(): void
    {
        config(['services.google.enabled' => true, 'services.google.client_id' => self::CLIENT_ID, 'services.google.client_secret' => self::CLIENT_SECRET, 'services.google.allow_registration' => true]);
        $this->send('')->assertSessionHas('success');

        $this->assertTrue($this->settings()->enabled);
        $this->assertSame(self::CLIENT_SECRET, $this->settings()->client_secret);
        $this->send('disable');
        $this->get('/sign-in')->assertDontSee('google-btn');
    }

    public function test_callback_url_mismatch_is_flagged(): void
    {
        config(['services.google.redirect' => 'http://www.example.com/auth/google/callback']);
        $this->get(self::URL)->assertSee('Google requires https://');
        config(['services.google.redirect' => 'https://www.example.com/auth/google/callback']);
        $this->get(self::URL)->assertSee('is not the one you are using now');
    }

    public function test_settings_forms_require_csrf(): void
    {
        $this->saveCredentials();
        $this->enforceCsrf();
        $this->send('enable', ['current_password' => 'password']);
        $this->assertFalse($this->settings()->enabled);
    }
}
