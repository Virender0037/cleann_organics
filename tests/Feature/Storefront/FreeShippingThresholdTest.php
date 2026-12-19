<?php

namespace Tests\Feature\Storefront;

use App\Models\Address;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Faq;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\ShippingRate;
use App\Models\ShippingZone;
use App\Models\User;
use App\Services\Shipping\FulfilmentService;
use App\Services\Storefront\StorefrontSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Confirmed 2026-12-19: ₹60 shipping below ₹499, free from ₹499 (after any coupon), from one admin setting that every
 * page, payment and courier amount follows.
 */
class FreeShippingThresholdTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Setting::setMany('storefront', ['free_shipping_threshold' => '499', 'flat_shipping_charge' => '60']);
        config(['services.razorpay.key' => 'rzp_test_x', 'services.razorpay.secret' => 'secret']);
    }

    private function product(): Product
    {
        $category = Category::firstOrCreate(['slug' => 'home'], ['name' => 'Home', 'status' => 'active']);

        return Product::create([
            'category_id' => $category->id, 'name' => 'Cleaner', 'slug' => 'cleaner-'.uniqid(), 'status' => 'active',
            'is_returnable' => false, 'return_days' => 7,
        ]);
    }

    private function variant(float $price, ?Product $product = null): ProductVariant
    {
        $product ??= $this->product();

        return $product->variants()->create([
            'variant_name' => 'Pack '.uniqid(), 'enable_tiered_pricing' => false, 'single_quantity' => 1, 'single_price' => $price,
            'stock_quantity' => 50, 'low_stock_quantity' => 1, 'stock_status' => 'in_stock',
            'is_default' => $product->variants()->doesntExist(), 'status' => 'active', 'sort_order' => 0, 'weight' => 0.5,
        ]);
    }

    private function addressFor(User $user): Address
    {
        return Address::create([
            'user_id' => $user->id, 'type' => 'shipping', 'name' => 'Asha Rao', 'phone' => '9876543210', 'address_line_1' => '12 MG Road',
            'city' => 'Pune', 'state' => 'Maharashtra', 'country' => 'India', 'pincode' => '411001', 'is_default' => true,
        ]);
    }

    private function coupon(string $code, string $type, float $value): void
    {
        Coupon::create([
            'code' => $code, 'type' => $type, 'value' => $value, 'minimum_order_amount' => 0, 'usage_limit' => 10, 'used_count' => 0,
            'start_date' => now()->subDay(), 'end_date' => now()->addDay(), 'status' => 'active',
        ]);
    }

    /** Adds the lines, checks cart and checkout show the same shipping, places the order. */
    private function order(array $lines, string $method = 'cod', ?string $coupon = null, float $expectedShipping = 0): Order
    {
        $user = User::factory()->create();
        $address = $this->addressFor($user);
        $this->actingAs($user);

        foreach ($lines as [$variant, $qty]) {
            $this->postJson('/cart/items', ['product_variant_id' => $variant->id, 'quantity' => $qty])->assertOk();
        }
        if ($coupon) {
            $this->post('/checkout/coupon', ['code' => $coupon]);
        }

        $this->get('/shopping-cart')->assertOk()->assertViewHas('shippingEstimate', $expectedShipping);
        $this->get('/checkout')->assertOk()->assertViewHas('shippingAmount', $expectedShipping);

        $this->post('/checkout', ['address_id' => $address->id, 'payment_method' => $method])->assertSessionHasNoErrors();

        return Order::where('user_id', $user->id)->with(['payment', 'items'])->sole();
    }

    private function nimbusPayload(Order $order): array
    {
        $shipment = new Shipment([
            'payment_type' => $order->payment_method === 'cod' ? 'cod' : 'prepaid',
            'package_weight_grams' => 600, 'package_length_cm' => 10, 'package_width_cm' => 8, 'package_height_cm' => 20,
        ]);

        return app(FulfilmentService::class)->orderPayload($order, $shipment);
    }

    public static function boundaries(): array
    {
        return [
            '498 pays 60' => [498, 60, 558],
            '498.99 pays 60' => [498.99, 60, 558.99],
            '499 is free' => [499, 0, 499],
            '500 is free' => [500, 0, 500],
        ];
    }

    #[DataProvider('boundaries')]
    public function test_cod_order_page_invoice_and_courier_collectable_agree(float $price, float $shipping, float $total): void
    {
        $order = $this->order([[$this->variant($price), 1]], 'cod', null, $shipping);

        $this->assertEquals($shipping, $order->shipping_amount);
        $this->assertEquals($total, $order->grand_total);
        $this->assertEquals($total, $order->payment->amount);

        $payload = $this->nimbusPayload($order);
        $this->assertEquals($total, $payload['order_collectable_amount']);
        $this->assertEquals($total, FulfilmentService::documentedOrderTotal($payload));

        $money = '₹'.number_format($total, 2);
        $shown = $shipping > 0 ? '₹60.00' : 'Free';
        $this->get(route('orders.show', $order))->assertOk()->assertSee($money)->assertSee($shown);
        $this->actingAs(User::factory()->create(['role' => 'superadmin']))
            ->get(route('admin.sales.orders.print', $order))->assertOk()->assertSee($money)->assertSee($shown);
    }

    #[DataProvider('boundaries')]
    public function test_razorpay_is_asked_for_exactly_the_order_total(float $price, float $shipping, float $total): void
    {
        Http::fake(['https://api.razorpay.com/v1/orders' => Http::response(['id' => 'order_ship'], 200)]);

        $order = $this->order([[$this->variant($price), 1]], 'razorpay', null, $shipping);

        $this->assertEquals($total, $order->grand_total);
        Http::assertSent(fn ($request) => $request['amount'] === (int) round($total * 100));
        $this->assertEmpty($this->nimbusPayload($order)['order_collectable_amount'] ?? 0, 'Prepaid: nothing to collect.');
    }

    public function test_a_coupon_that_takes_the_order_below_the_threshold_brings_shipping_back(): void
    {
        $this->coupon('MINUS50', 'fixed', 50);
        $this->coupon('TENOFF', 'percentage', 10);

        $below = $this->order([[$this->variant(520), 1]], 'cod', 'MINUS50', 60); // 470 after discount
        $this->assertEquals(530, $below->grand_total);
        $this->assertEquals(530, $this->nimbusPayload($below)['order_collectable_amount']);

        $exact = $this->order([[$this->variant(549), 1]], 'cod', 'MINUS50', 0); // exactly 499 after discount
        $this->assertEquals(499, $exact->grand_total);

        $percent = $this->order([[$this->variant(500), 1]], 'cod', 'TENOFF', 60); // 450 after discount
        $this->assertEquals(510, $percent->grand_total);
    }

    public function test_several_variants_are_judged_on_their_combined_value(): void
    {
        $product = $this->product();
        $small = $this->variant(99.5, $product);
        $large = $this->variant(300, $product);

        $below = $this->order([[$small, 1], [$large, 1]], 'cod', null, 60); // 399.50
        $this->assertEquals(459.5, $below->grand_total);

        $at = $this->order([[$small, 2], [$large, 1]], 'cod', null, 0); // exactly 499
        $this->assertEquals(499, $at->grand_total);
        $this->assertCount(2, $at->items);
    }

    public function test_a_guest_sees_the_charge_and_keeps_it_after_signing_in(): void
    {
        $user = User::factory()->create(['password' => 'Passw0rd-123']);
        $this->postJson('/cart/items', ['product_variant_id' => $this->variant(498)->id, 'quantity' => 1])->assertOk();

        $this->get('/shopping-cart')->assertViewHas('shippingEstimate', 60.0)->assertSee('₹558.00')->assertSee('Free shipping on orders above ₹499');
        $this->get('/checkout')->assertRedirect(); // ordering needs an account

        $this->post('/login', ['email' => $user->email, 'password' => 'Passw0rd-123'])->assertSessionHasNoErrors();
        $this->get('/checkout')->assertOk()->assertViewHas('shippingAmount', 60.0);
    }

    public function test_a_matching_zone_rate_replaces_the_flat_charge_only_below_the_threshold(): void
    {
        $zone = ShippingZone::create(['name' => 'Pune', 'zone_type' => 'city', 'city' => 'Pune', 'state' => 'Maharashtra', 'status' => 'active']);
        ShippingRate::create(['shipping_zone_id' => $zone->id, 'min_weight' => 0, 'shipping_charge' => 85, 'status' => 'active']);

        $user = User::factory()->create();
        $address = $this->addressFor($user);
        $this->actingAs($user)->postJson('/cart/items', ['product_variant_id' => $this->variant(498)->id, 'quantity' => 1]);
        $this->get('/checkout')->assertViewHas('shippingAmount', 85.0);
        $this->post('/checkout', ['address_id' => $address->id, 'payment_method' => 'cod']);
        $this->assertEquals(583, Order::sole()->grand_total);

        $this->postJson('/cart/items', ['product_variant_id' => $this->variant(499)->id, 'quantity' => 1]);
        $this->get('/checkout')->assertViewHas('shippingAmount', 0.0);
    }

    public function test_faq_shows_the_live_amount_and_the_migration_fixes_the_old_text(): void
    {
        $faq = Faq::create([
            'question' => 'Do you offer free shipping?', 'topic' => 'Shipping & Delivery', 'sort_order' => 1, 'status' => 'active',
            'answer' => 'Yes! Enjoy FREE shipping on all orders above ₹300. For orders below ₹300, a nominal shipping charge applies. Gift wrap is ₹30.',
        ]);
        $other = Faq::create(['question' => 'Other', 'answer' => 'For orders above ₹300 we add a gift.', 'topic' => 'Shipping & Delivery', 'sort_order' => 2, 'status' => 'active']);

        $migration = require database_path('migrations/2026_12_19_120000_use_live_free_shipping_amount_in_faq.php');
        $migration->up();
        $migration->up(); // harmless twice

        $this->assertSame('Yes! Enjoy FREE shipping on all orders of ₹{free_shipping_threshold} and above. For orders below ₹{free_shipping_threshold}, a nominal shipping charge applies. Gift wrap is ₹30.', $faq->fresh()->answer);
        $this->assertSame('For orders above ₹300 we add a gift.', $other->fresh()->answer);

        $this->get('/faq')->assertOk()->assertSee('all orders of ₹499 and above')->assertDontSee('{free_shipping_threshold}');
        Setting::setMany('storefront', ['free_shipping_threshold' => '650']);
        Setting::forget('storefront');
        $this->get('/faq')->assertSee('all orders of ₹650 and above');
        $this->assertStringContainsString('{free_shipping_threshold}', $faq->fresh()->answer, 'The stored text keeps the token.');
    }

    public function test_the_default_is_499_and_is_written_in_one_place(): void
    {
        Setting::query()->where('group', 'storefront')->delete();
        Setting::forget('storefront');
        $this->assertSame(499.0, app(StorefrontSettings::class)->freeShippingThreshold());

        $files = [];
        foreach (['views', 'views/products', 'views/orders', 'views/components/frontend'] as $folder) {
            $files = array_merge($files, glob(resource_path($folder.'/*.blade.php')));
        }
        foreach (['Services/Storefront', 'Services/Shipping', 'Services/Payment', 'Http/Controllers/Storefront'] as $folder) {
            $files = array_merge($files, glob(app_path($folder.'/*.php')));
        }
        $this->assertGreaterThan(40, count($files));
        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression('/(shipping|orders)[^\n]{0,40}₹(300|399|499)\b/iu', file_get_contents($file), $file);
        }
    }
}
