<?php

namespace Tests\Feature\Storefront;

use App\Models\Address;
use App\Models\Category;
use App\Models\Coupon;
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
use App\Support\AdminAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * An empty or unusable shipping setting must never send orders for free (approved 2026-12-27: ₹60 below ₹499).
 * FreeShippingThresholdTest covers the same amounts when they are saved.
 */
class ShippingFallbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.razorpay.key' => 'rzp_test_x', 'services.razorpay.secret' => 'secret']);
    }

    private function save(array $values): void
    {
        Setting::setMany('storefront', $values);
        Setting::forget('storefront');
    }

    private function variant(float $price, float $weight = 0.5): ProductVariant
    {
        $category = Category::firstOrCreate(['slug' => 'home'], ['name' => 'Home', 'status' => 'active']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Cleaner', 'slug' => 'cleaner-'.uniqid(), 'status' => 'active', 'is_returnable' => false, 'return_days' => 7]);

        return $product->variants()->create(['variant_name' => 'Pack', 'enable_tiered_pricing' => false, 'single_quantity' => 1, 'single_price' => $price,
            'stock_quantity' => 50, 'low_stock_quantity' => 1, 'stock_status' => 'in_stock', 'is_default' => true, 'status' => 'active', 'sort_order' => 0, 'weight' => $weight]);
    }

    private function order(float $price, string $method = 'cod', ?string $coupon = null, float $weight = 0.5): Order
    {
        $user = User::factory()->create();
        $address = Address::create(['user_id' => $user->id, 'type' => 'shipping', 'name' => 'Asha Rao', 'phone' => '9876543210', 'address_line_1' => '12 MG Road',
            'city' => 'Pune', 'state' => 'Maharashtra', 'country' => 'India', 'pincode' => '411001', 'is_default' => true]);
        $this->actingAs($user)->postJson('/cart/items', ['product_variant_id' => $this->variant($price, $weight)->id, 'quantity' => 1])->assertOk();

        if ($coupon) {
            $this->post('/checkout/coupon', ['code' => $coupon]);
        }

        $shown = $this->get('/checkout')->assertOk()->viewData('shippingAmount');
        $this->post('/checkout', ['address_id' => $address->id, 'payment_method' => $method])->assertSessionHasNoErrors();
        $order = Order::where('user_id', $user->id)->with(['payment', 'items'])->sole();
        $this->assertEquals($shown, $order->shipping_amount, 'Checkout showed another charge than the order.');

        return $order;
    }

    private function collectable(Order $order): float
    {
        $shipment = new Shipment(['payment_type' => $order->payment_method === 'cod' ? 'cod' : 'prepaid', 'package_weight_grams' => 600, 'package_length_cm' => 10, 'package_width_cm' => 8, 'package_height_cm' => 20]);

        return (float) (app(FulfilmentService::class)->orderPayload($order, $shipment)['order_collectable_amount'] ?? 0);
    }

    private function rate(array $values): void
    {
        $zone = ShippingZone::firstOrCreate(['name' => 'Pune'], ['zone_type' => 'city', 'city' => 'Pune', 'state' => 'Maharashtra', 'status' => 'active']);
        ShippingRate::query()->delete();
        ShippingRate::create($values + ['shipping_zone_id' => $zone->id, 'min_weight' => 0, 'shipping_charge' => 85, 'status' => 'active']);
    }

    public static function unusable(): array
    {
        return ['nothing saved' => [[]], 'empty' => [['flat_shipping_charge' => '']], 'zero' => [['flat_shipping_charge' => '0']], 'negative' => [['flat_shipping_charge' => '-60']],
            'text' => [['flat_shipping_charge' => '₹60']], 'free limit empty' => [['free_shipping_threshold' => '']], 'free limit zero' => [['free_shipping_threshold' => '0', 'flat_shipping_charge' => '60']],
            'free limit text' => [['free_shipping_threshold' => 'abc', 'flat_shipping_charge' => '60']]];
    }

    #[DataProvider('unusable')]
    public function test_an_unusable_setting_still_charges_60_below_499(array $saved): void
    {
        $this->save($saved);
        $this->assertTrue(app(StorefrontSettings::class)->shippingNeedsSaving());
        $this->assertEquals([60, 558], [($order = $this->order(498))->shipping_amount, $order->grand_total]);
        $this->assertEquals([0, 499], [($order = $this->order(499))->shipping_amount, $order->grand_total]);
    }

    public static function methods(): array
    {
        $rows = [];

        foreach (['cod', 'razorpay', 'bank_transfer'] as $method) {
            foreach ([498 => 60, 499 => 0, 500 => 0] as $price => $shipping) {
                $rows["$method $price"] = [$method, $price, $shipping];
            }
        }

        return $rows;
    }

    #[DataProvider('methods')]
    public function test_every_payment_method_asks_for_the_same_total(string $method, int $price, int $shipping): void
    {
        Http::fake(['https://api.razorpay.com/v1/orders' => Http::response(['id' => 'order_x'], 200)]);
        $order = $this->order($price, $method);

        $this->assertEquals([$shipping, $price + $shipping, $price + $shipping], [$order->shipping_amount, $order->grand_total, $order->payment->amount]);
        $this->assertEquals($method === 'cod' ? $price + $shipping : 0, $this->collectable($order), 'The courier collects exactly the unpaid total.');

        if ($method === 'razorpay') {
            Http::assertSent(fn ($request) => $request['amount'] === ($price + $shipping) * 100);
        }
    }

    public function test_a_discount_is_taken_off_before_the_limit_is_checked(): void
    {
        foreach (['MINUS50' => ['fixed', 50], 'TENOFF' => ['percentage', 10]] as $code => [$type, $value]) {
            Coupon::create(['code' => $code, 'type' => $type, 'value' => $value, 'minimum_order_amount' => 0, 'usage_limit' => 10, 'used_count' => 0, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(), 'status' => 'active']);
        }

        $below = $this->order(548, 'cod', 'MINUS50');
        $this->assertEquals([60, 558, 558], [$below->shipping_amount, $below->grand_total, $this->collectable($below)]);
        $this->assertEquals([0, 499], [($exact = $this->order(549, 'cod', 'MINUS50'))->shipping_amount, $exact->grand_total]);
        $this->assertEquals([60, 510], [($percent = $this->order(500, 'cod', 'TENOFF'))->shipping_amount, $percent->grand_total]);
    }

    public function test_zone_rates_still_come_first_and_a_broken_rate_is_not_free(): void
    {
        $this->rate([]);
        $this->assertEquals(85, $this->order(498)->shipping_amount);
        $this->assertEquals(0, $this->order(499)->shipping_amount);

        $this->rate(['free_shipping_above' => 300]);
        $this->assertEquals([85, 0], [$this->order(299)->shipping_amount, $this->order(300)->shipping_amount]);

        $this->rate(['free_shipping_above' => 0]); // would have made every parcel of the zone free
        $this->assertEquals(85, $this->order(100)->shipping_amount);

        $this->rate(['shipping_charge' => -20]);
        $this->assertEquals(60, $this->order(100)->shipping_amount);

        $this->rate(['shipping_charge' => 0]); // saved as free on purpose
        $this->assertEquals(0, $this->order(100)->shipping_amount);

        $this->rate(['max_weight' => 1]); // the parcel is heavier than every rate of its zone
        $this->assertEquals(60, $this->order(100, weight: 3)->shipping_amount);
    }

    public function test_the_admin_cannot_save_an_empty_or_free_charge(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $good = ['free_shipping_threshold' => 499, 'flat_shipping_charge' => 60, 'gift_voucher_threshold' => 999, 'voucher_value' => 150];
        $url = route('admin.settings.storefront.update');

        foreach (['', '0', '-5', 'abc'] as $bad) {
            $this->actingAs($admin)->put($url, ['flat_shipping_charge' => $bad] + $good)->assertSessionHasErrors('flat_shipping_charge');
            $this->actingAs($admin)->put($url, ['free_shipping_threshold' => $bad] + $good)->assertSessionHasErrors('free_shipping_threshold');
        }

        $page = $this->actingAs($admin)->get(route('admin.settings.storefront.index'))->assertOk()->assertSee('Save once to confirm them');
        $this->assertMatchesRegularExpression('/name="flat_shipping_charge"[^>]*value="60"/', $page->getContent());
        $this->assertStringContainsString('shipping setting to confirm', json_encode(AdminAlerts::all()));

        $this->actingAs($admin)->put($url, $good)->assertSessionHasNoErrors();
        Setting::forget('storefront');
        $this->assertFalse(app(StorefrontSettings::class)->shippingNeedsSaving());
        $this->assertStringNotContainsString('shipping setting to confirm', json_encode(AdminAlerts::all()));

        $zone = ShippingZone::create(['name' => 'X', 'zone_type' => 'city', 'city' => 'X', 'state' => 'Y', 'status' => 'active']);
        $rate = ['shipping_zone_id' => $zone->id, 'min_weight' => 0, 'shipping_charge' => 40, 'status' => 'active'];
        $this->actingAs($admin)->post(route('admin.shipping.rates.store'), $rate + ['free_shipping_above' => 0])->assertSessionHasErrors('free_shipping_above');
        $this->actingAs($admin)->post(route('admin.shipping.rates.store'), $rate)->assertSessionHasNoErrors();
    }
}
