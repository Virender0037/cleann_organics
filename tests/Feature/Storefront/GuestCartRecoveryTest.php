<?php

namespace Tests\Feature\Storefront;

use App\Models\CartItem;
use App\Models\Category;
use App\Models\GuestCart;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Guest cart recovery (2026-12-04): a guest's cart survives the session expiring, via a database copy reachable only
 * with the browser's encrypted `guest_cart` cookie. Only ids and quantities are kept: price, stock and availability
 * are re-checked every time.
 */
class GuestCartRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private function variant(array $overrides = [], string $name = 'Neem Soap'): ProductVariant
    {
        $category = Category::create(['name' => 'Soaps', 'slug' => 'soaps-'.uniqid(), 'status' => 'active']);
        $product = Product::create([
            'category_id' => $category->id, 'name' => $name, 'slug' => Str::slug($name).'-'.uniqid(),
            'status' => 'active', 'is_returnable' => false, 'return_days' => 7,
        ]);

        return $product->variants()->create(array_merge([
            'variant_name' => '100 g', 'enable_tiered_pricing' => false, 'single_quantity' => 1, 'single_price' => 120,
            'stock_quantity' => 10, 'low_stock_quantity' => 2, 'stock_status' => 'in_stock', 'is_default' => true,
            'status' => 'active', 'sort_order' => 0,
        ], $overrides));
    }

    private function add(ProductVariant $variant, int $qty = 1)
    {
        return $this->postJson('/cart/items', ['product_variant_id' => $variant->id, 'quantity' => $qty]);
    }

    /** The cookie the browser keeps, as it would send it back. */
    private function recoveryToken($response): string
    {
        $cookie = $response->getCookie('guest_cart');
        $this->assertNotNull($cookie, 'A guest_cart cookie is set.');
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), $cookie->getExpiresTime(), 5);

        return $cookie->getValue();
    }

    /** The session expired: a new visit with only the guest_cart cookie. */
    private function newSessionWith(?string $token): void
    {
        Auth::forgetGuards();
        $this->flushSession();
        $this->defaultCookies = [];

        if ($token !== null) {
            // Browsers send cookies with same-origin fetch(); the test client only does for JSON with credentials.
            $this->withCredentials()->withCookie('guest_cart', $token);
        }
    }

    public function test_a_guest_cart_survives_the_session_expiring(): void
    {
        $variant = $this->variant();
        $token = $this->recoveryToken($this->add($variant, 2));

        $saved = GuestCart::sole();
        $this->assertSame([$variant->id => 2], $saved->items, 'Only ids and quantities are stored.');
        $this->assertSame(hash('sha256', $token), $saved->token_hash, 'The token itself is never stored.');

        $this->newSessionWith($token);

        $this->getJson('/cart/mini')->assertOk()->assertJson(['itemCount' => 2]);
    }

    public function test_recovered_lines_use_current_price_stock_and_availability(): void
    {
        $variant = $this->variant();
        $gone = $this->variant([], 'Retired Soap');
        $token = null;
        $token = $this->recoveryToken($this->add($variant, 5));
        $this->add($gone, 1);

        $variant->update(['single_price' => 150, 'stock_quantity' => 3]);
        $gone->product->update(['status' => 'inactive']);

        $this->newSessionWith($token);
        $page = $this->get('/shopping-cart')->assertOk();

        $page->assertSee('150');            // today's price, not the price when added
        $this->assertSame(3, $this->app['session']->get('cart')[$variant->id], 'Clamped to current stock.');
    }

    public function test_another_browser_or_a_tampered_cookie_gets_nothing(): void
    {
        $this->add($this->variant(), 1);

        $this->newSessionWith(Str::random(64));
        $this->getJson('/cart/mini')->assertJson(['itemCount' => 0]);

        $this->newSessionWith('../../etc/passwd');
        $this->getJson('/cart/mini')->assertJson(['itemCount' => 0]);
    }

    public function test_signing_in_merges_the_recovered_cart_without_duplicates_and_drops_the_copy(): void
    {
        $variant = $this->variant();
        $customer = User::factory()->create(['role' => 'customer']);

        // The customer already has 2 of it in their account cart.
        $this->actingAs($customer, 'web');
        $this->add($variant, 2);
        $this->post('/logout');

        // As a guest they add 3 more, then the session expires.
        Auth::forgetGuards();
        $token = $this->recoveryToken($this->add($variant, 3));
        $this->newSessionWith($token);

        $response = $this->post('/login', ['email' => $customer->email, 'password' => 'password']);

        $this->assertSame(1, CartItem::where('product_variant_id', $variant->id)->count(), 'One line, not two.');
        $this->assertSame(5, CartItem::where('product_variant_id', $variant->id)->value('quantity'));
        $this->assertSame(0, GuestCart::count(), 'The saved guest cart is gone once merged.');
        $this->assertTrue($response->getCookie('guest_cart')?->isCleared() ?? false, 'The cookie is cleared.');
    }

    public function test_an_admin_sign_in_does_not_take_over_the_guest_cart(): void
    {
        $variant = $this->variant();
        $admin = User::factory()->create(['role' => 'superadmin']);
        $this->add($variant, 1);

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password']);

        $this->assertSame(0, CartItem::count());
        $this->assertSame(1, GuestCart::count());
    }

    public function test_emptying_the_cart_deletes_the_saved_copy(): void
    {
        $token = $this->recoveryToken($this->add($this->variant(), 1));
        $this->assertSame(1, GuestCart::count());

        $this->withCredentials()->withCookie('guest_cart', $token)->deleteJson('/cart');

        $this->assertSame(0, GuestCart::count());
    }

    public function test_saved_carts_expire_after_30_days_and_are_pruned(): void
    {
        $token = $this->recoveryToken($this->add($this->variant(), 1));

        $this->travel(31)->days();
        $this->newSessionWith($token);
        $this->getJson('/cart/mini')->assertJson(['itemCount' => 0]);

        $this->artisan('carts:prune-guest')->assertSuccessful();
        $this->assertSame(0, GuestCart::count());
    }

    public function test_page_views_do_not_rewrite_the_saved_cart(): void
    {
        $this->add($this->variant(), 1);
        $updatedAt = GuestCart::sole()->updated_at;

        $this->travel(5)->minutes();
        $this->get('/shop');
        $this->get('/shopping-cart');

        $this->assertEquals($updatedAt, GuestCart::sole()->updated_at);
    }
}
