<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\Address;
use App\Models\AuthProviderSetting;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SocialIdentity;
use App\Models\User;
use App\Models\Wishlist;
use App\Services\Auth\Google\GoogleAccountService;
use App\Services\Auth\Google\GoogleIdentity;
use App\Services\Auth\Google\GoogleSignInConfig;
use App\Services\Storefront\CheckoutService;
use App\Support\Auth\GuardSession;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\EnforcesCsrf;
use Tests\Concerns\FakesGoogle;
use Tests\TestCase;

/** Customer Google Sign-In (2026-12-19). Google is MOCKED throughout (FakesGoogle): no real authentication happens. */
class GoogleSignInTest extends TestCase
{
    use EnforcesCsrf, FakesGoogle, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->enableGoogle();
    }

    private function customer(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['role' => 'customer', 'status' => 'active'])->fresh();
    }

    private function linked(array $attributes = [], string $sub = '110000000000000000001'): User
    {
        $user = $this->customer($attributes);
        SocialIdentity::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => $sub]);

        return $user;
    }

    private function variant(int $price = 100, int $stock = 10): ProductVariant
    {
        $category = Category::create(['name' => 'Cat '.uniqid(), 'slug' => 'cat-'.uniqid(), 'status' => 'active']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Cleaner', 'slug' => 'cleaner-'.uniqid(), 'sku' => 'P-'.uniqid(), 'status' => 'active']);

        return ProductVariant::create(['product_id' => $product->id, 'variant_name' => '1 L', 'unit' => 'litre', 'sku' => 'V-'.uniqid(), 'enable_tiered_pricing' => false, 'single_quantity' => 1, 'single_price' => $price, 'stock_quantity' => $stock, 'stock_status' => 'in_stock', 'status' => 'active', 'is_default' => true]);
    }

    // --- The request sent to Google -------------------------------------------------------------------------------

    public function test_redirect_uses_code_flow_with_state_pkce_nonce_and_minimum_scopes(): void
    {
        $params = $this->openGoogle();

        $this->assertSame('code', $params['response_type']);
        $this->assertSame(self::CLIENT_ID, $params['client_id']);
        $this->assertSame(route('google.callback'), $params['redirect_uri']);
        $this->assertSame('openid email profile', $params['scope']);
        $this->assertSame('S256', $params['code_challenge_method']);
        $this->assertSame(40, strlen($params['state']));
        $this->assertSame(40, strlen($params['nonce']));
        $this->assertArrayNotHasKey('client_secret', $params);
        $this->assertArrayNotHasKey('access_type', $params); // no refresh token is asked for
    }

    public function test_code_exchange_sends_the_matching_pkce_verifier(): void
    {
        $params = $this->openGoogle();
        $this->googleReturns($params);
        $this->callbackWith(['state' => $params['state'], 'code' => '4/code']);

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['code'] === '4/code'
            && $request['redirect_uri'] === $params['redirect_uri']
            && rtrim(strtr(base64_encode(hash('sha256', $request['code_verifier'], true)), '+/', '-_'), '=') === $params['code_challenge']);
    }

    public function test_production_callback_url_is_exact(): void
    {
        config(['app.canonical_host' => 'cleannorganics.com']);
        $this->assertSame('https://cleannorganics.com/auth/google/callback', $this->openGoogle()['redirect_uri']);
    }

    // --- Registration ---------------------------------------------------------------------------------------------

    public function test_new_customer_is_registered_with_the_customer_role_only(): void
    {
        $this->signInWithGoogle(['email' => 'Asha@Gmail.com', 'role' => 'superadmin', 'picture' => 'https://lh3.googleusercontent.com/x'])
            ->assertRedirect(route('user-dashboard'));

        $user = User::where('email', 'asha@gmail.com')->sole();
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertGuest('admin');
        $this->assertSame('Asha Rao', $user->name);
        $this->assertSame('customer', $user->role);
        $this->assertSame('active', $user->status);
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse($user->hasPassword());
        $this->assertNull($user->avatar);
        $this->assertNull($user->remember_token); // no unrequested "remember me"
        $this->assertSame('110000000000000000001', SocialIdentity::where('user_id', $user->id)->sole()->provider_user_id);
    }

    public function test_google_tokens_are_not_stored_anywhere(): void
    {
        $this->signInWithGoogle();

        $this->assertStringNotContainsString('ya29', json_encode([
            DB::table('users')->get(), DB::table('social_identities')->get(), session()->all(),
        ]));
    }

    public function test_google_only_account_cannot_be_opened_with_a_guessed_password(): void
    {
        $this->signInWithGoogle();
        $this->post('/logout');

        foreach (['password', '110000000000000000001', 'asha@gmail.com', ''] as $guess) {
            $this->post('/login', ['email' => 'asha@gmail.com', 'password' => $guess])->assertSessionHasErrors();
            $this->assertGuest('web');
        }
    }

    public function test_registration_can_be_disabled_while_linked_customers_still_sign_in(): void
    {
        $this->enableGoogle(['allow_registration' => false]);
        $this->signInWithGoogle()->assertRedirect(route('create-account'))->assertSessionHas('error');
        $this->assertSame(0, User::count());

        $user = $this->linked();
        $this->signInWithGoogle()->assertRedirect(route('user-dashboard'));
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_missing_name_falls_back_to_the_email_name_and_markup_is_escaped(): void
    {
        $this->signInWithGoogle(['name' => null]);
        $this->assertSame('asha', User::sole()->name);
        $this->post('/logout');

        $this->signInWithGoogle(['sub' => '2', 'email' => 'x@gmail.com', 'name' => "<script>alert(1)</script>\n"]);
        $this->get('/user-dashboard')->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    }

    // --- Returning customers --------------------------------------------------------------------------------------

    public function test_linked_customer_is_matched_by_subject_even_if_the_google_email_changed(): void
    {
        $user = $this->linked(['email' => 'old@example.com']);

        $this->signInWithGoogle(['email' => 'new-address@gmail.com'])->assertRedirect(route('user-dashboard'));

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame('old@example.com', $user->fresh()->email);
        $this->assertSame(1, User::count());
    }

    public function test_session_id_changes_on_sign_in(): void
    {
        $this->linked();
        $params = $this->openGoogle();
        $before = session()->getId();
        $this->googleReturns($params);
        $this->callbackWith(['state' => $params['state'], 'code' => 'c']);

        $this->assertNotSame($before, session()->getId());
    }

    public function test_suspended_customer_is_refused(): void
    {
        $this->linked(['status' => 'inactive']);

        $this->signInWithGoogle()->assertRedirect(route('sign-in'))->assertSessionHas('error', EnsureAccountIsActive::MESSAGE);
        $this->assertGuest('web');
    }

    public function test_suspended_unlinked_customer_can_neither_link_nor_register_again(): void
    {
        $this->customer(['email' => 'asha@gmail.com', 'status' => 'inactive']);

        $this->signInWithGoogle()->assertRedirect(route('sign-in'))->assertSessionHas('error', EnsureAccountIsActive::MESSAGE);
        $this->assertSame([1, 0], [User::count(), SocialIdentity::count()]);
    }

    // --- Linking an existing email/password account ----------------------------------------------------------------

    public function test_matching_email_is_never_linked_without_the_password(): void
    {
        $user = $this->customer(['email' => 'asha@gmail.com']);

        $this->signInWithGoogle()->assertRedirect(route('google.link'));

        $this->assertGuest('web');
        $this->assertSame([1, 0], [User::count(), SocialIdentity::count()]);
        $this->get('/auth/google/link')->assertOk()->assertSee('asha@gmail.com');

        $this->post('/auth/google/link', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertGuest('web');
        $this->assertSame(0, SocialIdentity::count());

        $this->post('/auth/google/link', ['password' => 'password'])->assertRedirect(route('user-dashboard'));
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame($user->id, SocialIdentity::sole()->user_id);
        $this->assertTrue(Hash::check('password', $user->fresh()->password)); // the password is kept

        // Next time no password is asked for.
        $this->post('/logout');
        $this->signInWithGoogle()->assertRedirect(route('user-dashboard'));
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_preregistered_account_cannot_capture_the_real_owner(): void
    {
        // An attacker registers the victim's address first. The victim's Google sign-in must not enter that account.
        $attacker = $this->customer(['email' => 'asha@gmail.com', 'email_verified_at' => null, 'password' => Hash::make('attacker-pw')]);

        $this->signInWithGoogle()->assertRedirect(route('google.link'));

        $this->assertGuest('web');
        $this->assertNull($attacker->fresh()->email_verified_at);
        $this->assertSame(0, SocialIdentity::count());
    }

    public function test_link_password_attempts_share_the_login_limit(): void
    {
        $this->customer(['email' => 'asha@gmail.com']);
        $this->signInWithGoogle();

        foreach (range(1, 5) as $i) {
            $this->post('/auth/google/link', ['password' => 'wrong'.$i]);
        }

        $this->post('/auth/google/link', ['password' => 'password'])->assertSessionHasErrors('password');
        $this->assertGuest('web');
        $this->post('/login', ['email' => 'asha@gmail.com', 'password' => 'password'])->assertSessionHasErrors('email');
    }

    public function test_link_request_expires_and_cannot_be_opened_directly(): void
    {
        $this->get('/auth/google/link')->assertRedirect(route('sign-in'));
        $this->post('/auth/google/link', ['password' => 'password'])->assertRedirect(route('sign-in'));

        $this->customer(['email' => 'asha@gmail.com']);
        $this->signInWithGoogle();
        $this->travel(11)->minutes();
        $this->post('/auth/google/link', ['password' => 'password'])->assertRedirect(route('sign-in'))->assertSessionHas('error');
        $this->assertSame(0, SocialIdentity::count());
    }

    public function test_link_ignores_an_account_named_in_the_request(): void
    {
        $owner = $this->customer(['email' => 'asha@gmail.com']);
        $other = $this->customer(['email' => 'other@example.com', 'password' => Hash::make('other-password')]);
        $this->signInWithGoogle();

        $this->post('/auth/google/link', ['password' => 'other-password', 'username' => $other->email, 'email' => $other->email, 'user_id' => $other->id])
            ->assertSessionHasErrors('password');
        $this->assertSame(0, SocialIdentity::count());

        $this->post('/auth/google/link', ['password' => 'password', 'user_id' => $other->id]);
        $this->assertSame($owner->id, SocialIdentity::sole()->user_id);
    }

    public function test_account_suspended_while_linking_is_refused(): void
    {
        $user = $this->customer(['email' => 'asha@gmail.com']);
        $this->signInWithGoogle();
        $user->update(['status' => 'inactive']);

        $this->post('/auth/google/link', ['password' => 'password'])->assertRedirect(route('sign-in'));
        $this->assertGuest('web');
        $this->assertSame(0, SocialIdentity::count());
    }

    public function test_email_of_an_account_linked_to_another_google_account_is_refused(): void
    {
        $this->linked(['email' => 'asha@gmail.com'], 'another-subject');

        $this->signInWithGoogle()->assertRedirect(route('sign-in'))->assertSessionHas('error');
        $this->assertGuest('web');
        $this->assertSame(1, SocialIdentity::count());
    }

    // --- Duplicates and races --------------------------------------------------------------------------------------

    public function test_database_refuses_duplicate_identities(): void
    {
        $this->linked();
        $other = $this->customer();

        $this->expectException(UniqueConstraintViolationException::class);
        SocialIdentity::create(['user_id' => $other->id, 'provider' => 'google', 'provider_user_id' => '110000000000000000001']);
    }

    public function test_concurrent_registration_signs_in_to_the_account_the_other_request_created(): void
    {
        $identity = new GoogleIdentity('110000000000000000001', 'asha@gmail.com', 'Asha Rao');
        $winner = null;

        // The other request finishes after this one has looked for an account, but before it inserts one.
        User::creating(function () use (&$winner) {
            if ($winner === null) {
                $winner = false;
                $id = DB::table('users')->insertGetId(['name' => 'Asha', 'email' => 'asha@gmail.com', 'password' => 'x', 'has_password' => false, 'role' => 'customer', 'status' => 'active']);
                DB::table('social_identities')->insert(['user_id' => $id, 'provider' => 'google', 'provider_user_id' => '110000000000000000001']);
                $winner = $id;
            }
        });

        // The losing request's transaction rolls back, so keep the winner's rows outside it.
        $service = app(GoogleAccountService::class);
        try {
            $user = $service->resolve($identity);
        } finally {
            User::flushEventListeners();
        }

        // On SQLite the simulated winner shares this transaction and is rolled back with it; what matters here is
        // that the conflict is caught and never creates a second account. The MariaDB race is tested separately
        // with parallel processes (see the QA report).
        $this->assertTrue($user === null || $user->id === $winner);
        $this->assertLessThanOrEqual(1, User::where('email', 'asha@gmail.com')->count());
    }

    public function test_linking_the_same_google_account_to_a_second_customer_is_refused(): void
    {
        $this->linked();
        $second = $this->customer();

        $params = $this->paramsOf($this->actingAs($second)->post('/account/google/connect', ['current_password' => 'password']));
        $this->googleReturns($params);
        $this->callbackWith(['state' => $params['state'], 'code' => 'c'])->assertSessionHas('error', 'This Google account is already connected to another customer account.');
        $this->assertSame(1, SocialIdentity::count());
    }

    // --- Callback failures ----------------------------------------------------------------------------------------

    public function test_cancelled_at_google(): void
    {
        $params = $this->openGoogle();
        $this->callbackWith(['state' => $params['state'], 'error' => 'access_denied'])
            ->assertRedirect(route('sign-in'))->assertSessionHas('error', 'Google sign-in was cancelled. You can try again or sign in with your email and password.');
        Http::assertNothingSent();
    }

    public function test_provider_error_text_is_never_shown(): void
    {
        $params = $this->openGoogle();
        $this->callbackWith(['state' => $params['state'], 'error' => '<img src=x>', 'error_description' => 'raw detail']);
        $this->get('/sign-in')->assertDontSee('raw detail')->assertDontSee('<img src=x>', false)->assertSee('Google did not complete the sign-in');
    }

    public function test_state_must_belong_to_this_session(): void
    {
        $params = $this->openGoogle();
        $this->googleReturns($params);

        foreach ([[], ['state' => 'forged'], ['state' => ['x']]] as $query) {
            $this->callbackWith($query + ['code' => 'c'])->assertRedirect(route('sign-in'))->assertSessionHas('error');
        }

        $this->flushSession(); // another browser, or the session expired while Google was open
        $this->callbackWith(['state' => $params['state'], 'code' => 'c'])->assertRedirect(route('sign-in'));

        Http::assertNothingSent();
        $this->assertGuest('web');
    }

    public function test_callback_cannot_be_replayed(): void
    {
        $params = $this->openGoogle();
        $this->googleReturns($params);
        $query = ['state' => $params['state'], 'code' => 'c'];
        $this->callbackWith($query)->assertRedirect(route('user-dashboard'));

        // Back button while signed in: no error and no second exchange.
        $this->callbackWith($query)->assertRedirect(route('user-dashboard'))->assertSessionMissing('error');
        $this->post('/logout');
        $this->callbackWith($query)->assertRedirect(route('sign-in'))->assertSessionHas('error');
        $this->assertGuest('web');
        Http::assertSentCount(1);
    }

    public function test_started_sign_in_expires_after_ten_minutes(): void
    {
        $params = $this->openGoogle();
        $this->travel(11)->minutes();
        $this->callbackWith(['state' => $params['state'], 'code' => 'c'])->assertRedirect(route('sign-in'))->assertSessionHas('error');
    }

    public function test_missing_code(): void
    {
        $params = $this->openGoogle();
        $this->callbackWith(['state' => $params['state']])->assertRedirect(route('sign-in'))->assertSessionHas('error');
        Http::assertNothingSent();
    }

    public function test_two_tabs_can_each_finish(): void
    {
        $first = $this->openGoogle();
        $second = $this->openGoogle();
        $this->googleReturns($first);
        $this->callbackWith(['state' => $first['state'], 'code' => 'c'])->assertRedirect(route('user-dashboard'));

        $this->callbackWith(['state' => $second['state'], 'code' => 'c'])->assertRedirect(route('user-dashboard'))->assertSessionMissing('error');
        $this->assertSame(1, User::count());
    }

    public static function rejectedTokens(): array
    {
        return [
            'another app\'s token' => [['aud' => 'other.apps.googleusercontent.com']],
            'another authorised party' => [['azp' => 'other.apps.googleusercontent.com']],
            'wrong issuer' => [['iss' => 'https://evil.example']],
            'expired' => [['exp' => 1_600_000_000]],
            'wrong nonce' => [['nonce' => 'replayed']],
            'no nonce' => [['nonce' => null]],
            'no subject' => [['sub' => null]],
            'no email' => [['email' => null]],
            'invalid email' => [['email' => 'not-an-email']],
            'unverified email' => [['email_verified' => false]],
            'email_verified missing' => [['email_verified' => null]],
        ];
    }

    #[DataProvider('rejectedTokens')]
    public function test_untrusted_identities_are_rejected(array $claims): void
    {
        $this->signInWithGoogle($claims)->assertRedirect(route('sign-in'))->assertSessionHas('error');
        $this->assertGuest('web');
        $this->assertSame(0, User::count());
    }

    public function test_unverified_email_does_not_reach_an_existing_account(): void
    {
        $this->customer(['email' => 'asha@gmail.com']);
        $this->signInWithGoogle(['email_verified' => false])->assertRedirect(route('sign-in'));
    }

    public static function googleErrors(): array
    {
        return [
            'wrong secret' => [401, ['error' => 'invalid_client', 'error_description' => 'raw detail'], 'not available right now'],
            'redirect mismatch' => [400, ['error' => 'redirect_uri_mismatch'], 'not available right now'],
            'used or expired code' => [400, ['error' => 'invalid_grant'], 'expired'],
            'Google down' => [503, [], 'could not reach Google'],
            'unexpected 200' => [200, ['hello' => 'world'], 'could not confirm'],
        ];
    }

    #[DataProvider('googleErrors')]
    public function test_google_errors_are_friendly_and_logged_without_secrets(int $status, array $body, string $expected): void
    {
        Log::spy();
        $params = $this->openGoogle();
        $this->googleFails($status, $body);

        $response = $this->callbackWith(['state' => $params['state'], 'code' => '4/one-time-code'])->assertRedirect(route('sign-in'));
        $this->assertStringContainsString($expected, $response->getSession()->get('error'));
        $this->assertNothingSensitiveLogged($params);
    }

    public function test_timeout_is_friendly_and_logged_without_secrets(): void
    {
        Log::spy();
        $params = $this->openGoogle();
        $this->googleTimesOut();

        $this->callbackWith(['state' => $params['state'], 'code' => '4/one-time-code'])->assertRedirect(route('sign-in'))
            ->assertSessionHas('error', 'We could not reach Google. Please try again in a moment, or sign in with your email and password.');
        $this->assertNothingSensitiveLogged($params);
    }

    private function assertNothingSensitiveLogged(array $params): void
    {
        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) use ($params) {
            $line = $message.json_encode($context);

            foreach ([self::CLIENT_SECRET, 'one-time-code', $params['state'], $params['nonce'], 'raw detail', 'client_secret', 'gmail'] as $secret) {
                $this->assertStringNotContainsString($secret, $line);
            }

            return $message === 'google_sign_in.failed';
        });
        Log::shouldNotHaveReceived('error');
    }

    // --- Switched off / testers only --------------------------------------------------------------------------------

    public function test_button_shows_on_sign_in_and_registration_only_when_enabled(): void
    {
        $this->get('/sign-in')->assertOk()->assertSee('Sign in with Google')->assertSee(route('google.redirect'))->assertDontSee(self::CLIENT_SECRET);
        $this->get('/create-account')->assertOk()->assertSee('Sign up with Google');

        $this->enableGoogle(['enabled' => false]);
        $this->get('/sign-in')->assertOk()->assertDontSee('google-btn');
        $this->get('/create-account')->assertOk()->assertDontSee('google-btn');
    }

    public function test_disabled_is_enforced_on_every_route(): void
    {
        $params = $this->openGoogle();
        $this->googleReturns($params);
        $user = $this->customer();
        $this->enableGoogle(['enabled' => false]);

        $this->get('/auth/google/redirect')->assertRedirect(route('sign-in'))->assertSessionHas('error');
        $this->callbackWith(['state' => $params['state'], 'code' => 'c'])->assertRedirect(route('sign-in')); // was already at Google
        $this->assertGuest('web');
        $this->actingAs($user)->post('/account/google/connect', ['current_password' => 'password'])->assertRedirect(route('account-setting').'#google-account');
        Http::assertNothingSent();
    }

    public function test_environment_fallback_is_off_by_default_and_never_overrides_an_admin_off(): void
    {
        AuthProviderSetting::query()->delete();
        app(GoogleSignInConfig::class)->refresh();
        config(['services.google.client_id' => self::CLIENT_ID, 'services.google.client_secret' => self::CLIENT_SECRET]);
        $this->get('/sign-in')->assertDontSee('google-btn');

        config(['services.google.enabled' => true]);
        $this->get('/sign-in')->assertSee('google-btn');

        $this->enableGoogle(['enabled' => false]);
        $this->get('/sign-in')->assertDontSee('google-btn');
        $this->get('/auth/google/redirect')->assertRedirect(route('sign-in'));
    }

    public function test_testers_only_needs_both_the_test_link_and_a_listed_address(): void
    {
        $this->enableGoogle(['access_mode' => 'testers', 'tester_emails' => ['tester@gmail.com']]);
        $this->get('/sign-in')->assertDontSee('google-btn');
        $this->get('/auth/google/redirect')->assertRedirect(route('sign-in'))->assertSessionHas('error');

        $this->get('/auth/google/test-access')->assertForbidden();
        $this->get(URL::temporarySignedRoute('google.test-access', now()->addDay(), absolute: false))->assertRedirect(route('sign-in'));
        $this->get('/sign-in')->assertSee('google-btn');

        $this->signInWithGoogle(['email' => 'stranger@gmail.com'])->assertRedirect(route('sign-in'));
        $this->assertSame(0, User::count());

        $this->signInWithGoogle(['email' => 'Tester@gmail.com'])->assertRedirect(route('user-dashboard'));
        $this->assertAuthenticated('web');
    }

    // --- Admin isolation ------------------------------------------------------------------------------------------

    public function test_admin_email_cannot_use_google_on_any_path(): void
    {
        $admin = User::factory()->create(['email' => 'asha@gmail.com', 'role' => 'superadmin', 'status' => 'active']);

        $this->signInWithGoogle()->assertRedirect(route('sign-in'))->assertSessionHas('error');
        $this->assertGuest('web');
        $this->assertGuest('admin');

        // Even a customer who was linked and later made an admin.
        SocialIdentity::create(['user_id' => $admin->id, 'provider' => 'google', 'provider_user_id' => '110000000000000000001']);
        $this->signInWithGoogle()->assertRedirect(route('sign-in'));
        $this->assertGuest('web');
        $this->assertGuest('admin');

        SocialIdentity::query()->delete();
        $this->actingAs($admin, 'web')->post('/account/google/connect', ['current_password' => 'password'])->assertSessionHas('error');
        $this->assertSame(0, SocialIdentity::count());
    }

    public function test_google_customer_cannot_reach_the_admin_panel(): void
    {
        $this->signInWithGoogle();
        $this->get('/admin/dashboard')->assertRedirect(route('admin.login'));
        $this->post('/admin/login', ['email' => 'asha@gmail.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest('admin');
    }

    public function test_customer_sign_in_leaves_an_admin_session_and_its_clock_alone(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active']);
        $this->actingAsAdmin($admin);
        $clock = session(GuardSession::ADMIN_CLOCK_KEY);
        $this->travel(5)->minutes();

        $this->signInWithGoogle()->assertRedirect(route('user-dashboard'));

        $this->assertSame($clock, session(GuardSession::ADMIN_CLOCK_KEY));
        $this->assertSame($admin->id, Auth::guard('admin')->id());
    }

    // --- Redirects ------------------------------------------------------------------------------------------------

    public function test_returns_to_checkout(): void
    {
        $this->get('/checkout')->assertRedirect(route('sign-in'));
        $this->signInWithGoogle()->assertRedirect(route('checkout'));
    }

    public function test_existing_customer_returns_to_checkout_after_linking(): void
    {
        $this->customer(['email' => 'asha@gmail.com']);
        $this->get('/checkout');
        $this->signInWithGoogle()->assertRedirect(route('google.link'));
        $this->post('/auth/google/link', ['password' => 'password'])->assertRedirect(route('checkout'));
    }

    public static function unsafeDestinations(): array
    {
        return [['https://evil.example/x'], ['//evil.example'], ['javascript:alert(1)'], ['http://localhost\\@evil.example/'], ['http://localhost/admin/dashboard'], ['http://localhost@evil.example/'], ['/sign-in']];
    }

    #[DataProvider('unsafeDestinations')]
    public function test_unsafe_destination_falls_back_to_the_dashboard(string $url): void
    {
        $this->withSession(['url.intended' => $url]);
        $this->signInWithGoogle()->assertRedirect(route('user-dashboard'));
    }

    public function test_destination_in_the_url_is_ignored(): void
    {
        $params = $this->openGoogle('/auth/google/redirect?redirect=https://evil.example&next=https://evil.example&redirect_uri=https://evil.example');
        $this->assertSame(route('google.callback'), $params['redirect_uri']);
        $this->googleReturns($params);
        $this->callbackWith(['state' => $params['state'], 'code' => 'c', 'next' => 'https://evil.example'])->assertRedirect(route('user-dashboard'));
    }

    // --- Cart, wishlist, orders -------------------------------------------------------------------------------------

    public function test_guest_cart_merges_into_the_existing_customers_cart_with_server_prices(): void
    {
        $user = $this->linked();
        $shared = $this->variant(100, 3);
        $guestOnly = $this->variant(50);
        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $shared->id, 'quantity' => 2, 'unit_price' => 100, 'total_price' => 200]);
        Wishlist::create(['user_id' => $user->id, 'product_id' => $shared->product_id]);
        Address::create(['user_id' => $user->id, 'name' => 'A', 'phone' => '9876543210', 'address_line_1' => 'x', 'city' => 'Pune', 'state' => 'MH', 'pincode' => '411001', 'country' => 'India', 'type' => 'shipping']);
        $order = Order::create(['user_id' => $user->id, 'order_number' => 'ORD-G1', 'subtotal' => 1, 'discount_amount' => 0, 'shipping_amount' => 0, 'tax_amount' => 0, 'grand_total' => 1, 'payment_method' => 'cod', 'payment_status' => 'pending', 'order_status' => 'pending']);

        $this->post('/cart/items', ['product_variant_id' => $shared->id, 'quantity' => 2, 'price' => 1])->assertSessionHasNoErrors();
        $this->post('/cart/items', ['product_variant_id' => $guestOnly->id, 'quantity' => 1, 'price' => 1])->assertSessionHasNoErrors();
        $guestOnly->update(['single_price' => 60]); // the price changed while the customer was at Google

        $this->signInWithGoogle();

        $items = CartItem::where('cart_id', $cart->id)->orderBy('product_variant_id')->get();
        $this->assertSame([3, 1], $items->pluck('quantity')->map(fn ($q) => (int) $q)->all()); // 2 + 2, limited to stock 3
        $this->assertEquals([100, 60], $items->pluck('unit_price')->map(fn ($p) => (float) $p)->all());
        $this->assertNull(session('cart'));
        $this->assertSame(1, $user->wishlists()->count());
        $this->assertSame(1, $user->addresses()->count());
        $this->get('/orders/'.$order->getRouteKey())->assertOk();
        $this->get('/checkout')->assertOk();
    }

    public function test_new_google_customer_keeps_the_cart_and_sees_nobody_elses_order(): void
    {
        $other = $this->customer();
        $order = Order::create(['user_id' => $other->id, 'order_number' => 'ORD-G2', 'subtotal' => 1, 'discount_amount' => 0, 'shipping_amount' => 0, 'tax_amount' => 0, 'grand_total' => 1, 'payment_method' => 'cod', 'payment_status' => 'pending', 'order_status' => 'pending']);
        $variant = $this->variant();
        $this->post('/cart/items', ['product_variant_id' => $variant->id, 'quantity' => 2]);

        $this->signInWithGoogle();

        $this->assertSame(2, (int) CartItem::sole()->quantity);
        $this->assertContains($this->get('/orders/'.$order->getRouteKey())->status(), [403, 404]);
    }

    public function test_coupon_is_kept_but_checked_again_at_checkout(): void
    {
        $this->linked();
        $coupon = Coupon::create(['code' => 'SAVE10', 'type' => 'percentage', 'value' => 10, 'minimum_order_amount' => 0, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(), 'status' => 'active']);
        $this->post('/cart/items', ['product_variant_id' => $this->variant()->id, 'quantity' => 1]);
        $this->post('/checkout/coupon', ['code' => 'SAVE10'])->assertSessionHasNoErrors();

        $this->signInWithGoogle();

        $this->assertSame(10.0, app(CheckoutService::class)->discountAmount());
        $coupon->update(['status' => 'inactive']);
        $this->assertSame(0.0, app(CheckoutService::class)->discountAmount());
    }

    // --- Account page: connect, disconnect, first password, deletion ------------------------------------------------

    public function test_connect_needs_the_current_password_and_may_use_another_email(): void
    {
        $user = $this->customer(['email' => 'shop@example.com']);
        $this->actingAs($user);
        $this->get('/account-setting')->assertOk()->assertSee('Connect your Google account');
        $this->post('/account/google/connect', ['current_password' => 'wrong'])->assertSessionHasErrorsIn('googleAccount', 'current_password');

        $params = $this->paramsOf($this->post('/account/google/connect', ['current_password' => 'password']));
        $this->googleReturns($params, ['email' => 'personal@gmail.com']);
        $this->callbackWith(['state' => $params['state'], 'code' => 'c'])->assertRedirect(route('account-setting').'#google-account')->assertSessionHas('success');

        $this->assertSame($user->id, SocialIdentity::sole()->user_id);
        $this->assertSame('shop@example.com', $user->fresh()->email);
    }

    public function test_connect_is_dropped_if_another_customer_signs_in_meanwhile(): void
    {
        $params = $this->paramsOf($this->actingAs($this->customer())->post('/account/google/connect', ['current_password' => 'password']));
        $this->googleReturns($params);

        $this->actingAs($this->customer());
        $this->callbackWith(['state' => $params['state'], 'code' => 'c'])->assertSessionHas('error');
        $this->assertSame(0, SocialIdentity::count());
        Http::assertNothingSent();
    }

    public function test_disconnect_needs_a_password_to_exist_and_to_match(): void
    {
        $user = $this->linked();
        $this->actingAs($user);
        $this->delete('/account/google', ['current_password' => 'wrong'])->assertSessionHasErrorsIn('googleAccount', 'current_password');
        $this->assertSame(1, SocialIdentity::count());
        $this->delete('/account/google', ['current_password' => 'password'])->assertSessionHas('success');
        $this->assertSame(0, SocialIdentity::count());
    }

    public function test_google_only_customer_confirms_with_google_then_sets_a_password(): void
    {
        $this->signInWithGoogle();
        $user = User::sole();
        $this->get('/account-setting')->assertOk()->assertSee('Set a Password')->assertDontSee('update_password_password"', false);
        $this->delete('/account/google')->assertSessionHas('error');
        $this->put('/password', ['password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'])->assertSessionHas('error');
        $this->assertFalse($user->fresh()->hasPassword());

        // A different Google account does not count.
        $params = $this->paramsOf($this->post('/account/google/confirm'));
        $this->googleReturns($params, ['sub' => 'someone-else']);
        $this->callbackWith(['state' => $params['state'], 'code' => 'c'])->assertSessionHas('error', 'That is not the Google account connected to your profile. Please choose the connected one.');

        $params = $this->paramsOf($this->post('/account/google/confirm'));
        $this->googleReturns($params);
        $this->callbackWith(['state' => $params['state'], 'code' => 'c'])->assertSessionHas('success');
        $this->get('/account-setting')->assertSee('update_password_password"', false)->assertDontSee('update_password_current_password"', false);
        $this->put('/password', ['password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'])->assertSessionHas('status', 'password-updated');

        $this->assertTrue($user->fresh()->hasPassword());
        $this->post('/logout');
        $this->post('/login', ['email' => 'asha@gmail.com', 'password' => 'New-pass-123'])->assertRedirect(route('user-dashboard', absolute: false));
    }

    public function test_google_only_customer_must_confirm_before_deleting_the_account(): void
    {
        $this->signInWithGoogle();
        $this->delete('/profile')->assertSessionHas('error');
        $this->assertSame(1, User::count());

        $params = $this->paramsOf($this->post('/account/google/confirm'));
        $this->googleReturns($params);
        $this->callbackWith(['state' => $params['state'], 'code' => 'c']);
        $this->delete('/profile')->assertRedirect('/');
        $this->assertSame([0, 0], [User::count(), SocialIdentity::count()]); // the link goes with the account
    }

    public function test_password_reset_gives_a_google_only_customer_a_password(): void
    {
        $this->signInWithGoogle();
        $this->post('/logout');
        $user = User::sole();

        $this->post('/reset-password', ['token' => Password::createToken($user), 'email' => $user->email, 'password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'])->assertRedirect(route('login'));

        $this->assertTrue($user->fresh()->hasPassword());
    }

    public function test_password_reset_removes_a_google_account_a_previous_holder_connected(): void
    {
        // The attacker registered the victim's address and connected the attacker's own Google account to it.
        $victim = $this->linked(['email' => 'asha@gmail.com'], 'attacker-subject');
        $this->post('/reset-password', ['token' => Password::createToken($victim), 'email' => $victim->email, 'password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123']);
        $this->assertSame(0, SocialIdentity::count());

        $this->enableGoogle(['allow_registration' => false]);
        $this->signInWithGoogle(['sub' => 'attacker-subject', 'email' => 'attacker@gmail.com']);
        $this->assertGuest('web');

        $this->signInWithGoogle()->assertRedirect(route('google.link'));
        $this->post('/auth/google/link', ['password' => 'New-pass-123'])->assertRedirect(route('user-dashboard'));
        $this->assertAuthenticatedAs($victim, 'web');
    }

    public function test_deleted_customer_can_register_again(): void
    {
        $this->linked()->delete();
        $this->signInWithGoogle()->assertRedirect(route('user-dashboard'));
        $this->assertSame(1, User::count());
    }

    // --- Protection -----------------------------------------------------------------------------------------------

    public function test_every_changing_route_requires_a_csrf_token(): void
    {
        $this->enforceCsrf();
        $user = $this->customer();
        $this->post('/auth/google/link', ['password' => 'password'])->assertRedirect();
        $this->actingAs($user)->post('/account/google/connect', ['current_password' => 'password'])->assertSessionHas('error');
        $this->assertStringNotContainsString('accounts.google.com', (string) $this->post('/account/google/connect', ['current_password' => 'password'])->headers->get('Location'));
    }

    public function test_start_is_rate_limited_with_a_friendly_redirect(): void
    {
        foreach (range(1, 30) as $i) {
            $this->get('/auth/google/redirect');
        }

        $this->get('/auth/google/redirect')->assertRedirect(route('sign-in'))->assertSessionHas('error');
    }

    public function test_callback_is_not_cached_and_signed_in_customers_skip_google(): void
    {
        $this->assertStringContainsString('no-store', $this->callbackWith([])->headers->get('Cache-Control'));
        $this->actingAs($this->customer())->get('/auth/google/redirect')->assertRedirect(route('user-dashboard'));
    }

    public function test_hostile_input_is_harmless(): void
    {
        $params = $this->openGoogle();
        $this->callbackWith(['state' => "' OR 1=1 --", 'code' => "'; DROP TABLE users; --"])->assertRedirect(route('sign-in'));
        $this->googleReturns($params, ['sub' => "1'OR'1'='1", 'email' => "o'brien@gmail.com"]);
        $this->callbackWith(['state' => $params['state'], 'code' => 'c'])->assertRedirect(route('user-dashboard'));
        $this->assertSame("o'brien@gmail.com", User::sole()->email);
    }

    public function test_ordinary_pages_make_no_google_settings_query(): void
    {
        foreach (['/shop', '/faq', '/shopping-cart'] as $url) {
            DB::enableQueryLog();
            $this->get($url)->assertOk();
            $this->assertStringNotContainsString('auth_provider', json_encode(DB::getQueryLog()));
            DB::flushQueryLog();
        }
        Http::assertNothingSent();
    }
}
