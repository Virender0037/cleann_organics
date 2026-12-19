<?php

namespace Tests\Feature\Auth;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Auth\GuardSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Support\Str;
use Tests\Concerns\EnforcesCsrf;
use Tests\TestCase;

/**
 * What a visitor sees when a page outlives its session (2026-12-04): readable messages instead of "419 Page Expired"
 * and "CSRF token mismatch.", with CSRF protection itself unchanged. "Expired" = the request arrived in a brand-new
 * session; "out of date" = a live session but a stale token (signed in/out in another tab).
 */
class SessionExpiryResponseTest extends TestCase
{
    use EnforcesCsrf, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enforceCsrf();
    }

    private function variant(): ProductVariant
    {
        $category = Category::create(['name' => 'Cleaners', 'slug' => 'cleaners-'.uniqid(), 'status' => 'active']);
        $product = Product::create([
            'category_id' => $category->id, 'name' => 'Floor Cleaner', 'slug' => 'floor-cleaner-'.uniqid(),
            'status' => 'active', 'is_returnable' => false, 'return_days' => 7,
        ]);

        return $product->variants()->create([
            'variant_name' => '500 ml', 'enable_tiered_pricing' => false, 'single_quantity' => 1, 'single_price' => 99,
            'stock_quantity' => 10, 'low_stock_quantity' => 2, 'stock_status' => 'in_stock', 'is_default' => true,
            'status' => 'active', 'sort_order' => 0,
        ]);
    }

    public function test_customer_session_lifetime_is_24_hours_and_ends_after_more_than_24_idle_hours(): void
    {
        $this->assertSame(1440, config('session.lifetime'));

        $handler = new DatabaseSessionHandler(DB::connection(), 'sessions', config('session.lifetime'), $this->app);
        $id = Str::random(40);
        $handler->write($id, 'payload');

        $this->travel(1440)->minutes();
        $this->assertSame('payload', $handler->read($id), 'Still valid at exactly 24 hours.');
        $handler->write($id, 'payload');   // activity extends it

        $this->travel(1439)->minutes();
        $this->assertSame('payload', $handler->read($id));

        $this->travel(1441)->minutes();
        $this->assertSame('', $handler->read($id), 'Gone after more than 24 idle hours.');
    }

    public function test_a_valid_token_still_passes(): void
    {
        $variant = $this->variant();
        $this->get('/shop');

        $this->postJson('/cart/items', ['product_variant_id' => $variant->id, 'quantity' => 1, '_token' => $this->sessionToken()])
            ->assertOk()->assertJson(['success' => true]);
    }

    public function test_an_expired_session_cart_request_gets_json_with_a_fresh_token_and_no_login_redirect(): void
    {
        $variant = $this->variant();

        $response = $this->postJson('/cart/items', ['product_variant_id' => $variant->id, 'quantity' => 1, '_token' => 'stale']);

        $response->assertStatus(419)->assertJson([
            'session_expired' => true,
            'login_url' => null,
            'message' => 'Your session expired after a period of inactivity. Please try again.',
        ]);
        $this->assertSame($this->sessionToken(), $response->json('csrf_token'));

        // The retry with that token (what cart.js does) works; nothing was added by the rejected attempt.
        $this->postJson('/cart/items', ['product_variant_id' => $variant->id, 'quantity' => 1, '_token' => $response->json('csrf_token')])
            ->assertOk()->assertJson(['itemCount' => 1]);
    }

    public function test_an_expired_session_wishlist_request_asks_to_sign_in_and_remembers_the_page(): void
    {
        $variant = $this->variant();
        $page = url('/products/'.$variant->product->slug);

        $this->postJson('/wishlist', ['product_id' => $variant->product_id, '_token' => 'stale'], ['Referer' => $page])
            ->assertStatus(419)
            ->assertJson(['session_expired' => true, 'login_url' => route('sign-in'), 'message' => 'Your session expired after a period of inactivity. Please sign in again.']);

        $this->assertSame($page, $this->app['session']->get('url.intended'));
    }

    public function test_a_signed_out_wishlist_request_gets_a_readable_401(): void
    {
        $variant = $this->variant();
        $this->get('/shop');

        $this->postJson('/wishlist', ['product_id' => $variant->product_id, '_token' => $this->sessionToken()])
            ->assertStatus(401)
            ->assertExactJson(['message' => 'Please sign in to continue.', 'login_url' => route('sign-in')]);
    }

    public function test_an_expired_checkout_post_goes_to_sign_in_and_back_to_checkout(): void
    {
        $this->post('/checkout', ['_token' => 'stale'], ['Referer' => url('/checkout')])
            ->assertRedirect(route('sign-in'))
            ->assertSessionHas('error', 'Your session expired after a period of inactivity. Please sign in again.');

        $this->assertSame(url('/checkout'), $this->app['session']->get('url.intended'));
    }

    public function test_a_stale_token_in_a_live_session_returns_to_the_page_with_the_input(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer, 'web');
        $this->get('/account-setting')->assertOk();   // live session

        $this->post('/addresses', ['_token' => 'stale-from-another-tab', 'name' => 'Asha', 'password' => 'secret'], ['Referer' => url('/account-setting')])
            ->assertRedirect(url('/account-setting'))
            ->assertSessionHas('error', 'This page was out of date (for example, you signed in or out in another tab). Please try again.')
            ->assertSessionHasInput('name', 'Asha')
            ->assertSessionMissing('_old_input.password');
    }

    public function test_a_stale_login_form_returns_to_sign_in_with_the_email_kept(): void
    {
        $this->post('/login', ['_token' => 'stale', 'email' => 'asha@example.com', 'password' => 'secret'], ['Referer' => url('/sign-in')])
            ->assertRedirect(url('/sign-in'))
            ->assertSessionHasInput('email', 'asha@example.com')
            ->assertSessionMissing('_old_input.password');
    }

    public function test_a_foreign_referer_is_never_used_as_a_redirect_target(): void
    {
        $this->post('/login', ['_token' => 'stale'], ['Referer' => 'https://evil.example/phish'])
            ->assertRedirect(url('/'));
    }

    public function test_an_expired_admin_form_goes_to_the_admin_login_and_back(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active']);
        $page = url('/admin/catalog/categories/create');

        $this->post('/admin/catalog/categories', ['_token' => 'stale'], ['Referer' => $page])
            ->assertRedirect(route('admin.login'))
            ->assertSessionHas('error');
        $this->assertSame($page, $this->app['session']->get(GuardSession::ADMIN_INTENDED_KEY));
        $this->assertNull($this->app['session']->get('url.intended'), 'The storefront return URL is untouched.');

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password', '_token' => $this->sessionToken()])
            ->assertRedirect($page);
    }

    public function test_the_csrf_check_still_rejects_a_forged_cross_site_post(): void
    {
        $customer = User::factory()->create();
        $this->actingAs($customer, 'web');
        $this->get('/user-dashboard');

        $this->post('/addresses', ['name' => 'X'], ['Referer' => 'https://evil.example/'])->assertRedirect(url('/'));
        $this->assertSame(0, $customer->addresses()->count());
    }
}
