<?php

namespace Tests\Feature\Storefront;

use App\Models\Address;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGatewaySetting;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Payment\RazorpayConfig;
use App\Services\Payment\RazorpayPaymentService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Razorpay Test Mode on the live site (2026-12-19): ordinary customers are not offered it, existing payments can still
 * settle, and test payments never count as sales. All Razorpay HTTP is faked.
 */
class RazorpayTestModeRestrictionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'services.razorpay.key' => 'rzp_test_x', 'services.razorpay.secret' => 'secret', 'services.razorpay.webhook_secret' => 'hook',
            'services.razorpay.test_customers' => ' Tester@Cleann.test , other@cleann.test',
        ]);
        $this->withoutMiddleware(ValidateCsrfToken::class); // only skipped by itself in the testing environment
        $this->app['env'] = 'production';
    }

    private function useSettings(string $mode): void
    {
        (PaymentGatewaySetting::where('gateway', 'razorpay')->first() ?? new PaymentGatewaySetting)->forceFill([
            'gateway' => 'razorpay', 'enabled' => true, 'mode' => $mode,
            'test_key_id' => 'rzp_test_x', 'test_key_secret' => 'secret', 'test_webhook_secret' => 'hook',
            'live_key_id' => 'rzp_live_y', 'live_key_secret' => 'live-secret', 'live_webhook_secret' => 'live-hook',
        ])->save();
        app(RazorpayConfig::class)->refresh();
    }

    private function readyToOrder(User $user): array
    {
        $category = Category::create(['name' => 'Home', 'slug' => 'home-'.uniqid(), 'status' => 'active']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Cleaner', 'slug' => 'c-'.uniqid(), 'status' => 'active', 'is_returnable' => false, 'return_days' => 7]);
        $variant = ProductVariant::create(['product_id' => $product->id, 'variant_name' => 'V', 'enable_tiered_pricing' => false, 'single_quantity' => 1, 'single_price' => 100, 'stock_quantity' => 10, 'low_stock_quantity' => 1, 'stock_status' => 'in_stock', 'is_default' => true, 'status' => 'active', 'sort_order' => 0]);
        $address = Address::create(['user_id' => $user->id, 'type' => 'shipping', 'name' => 'A B', 'phone' => '9876543210', 'address_line_1' => '1 Road', 'city' => 'Pune', 'state' => 'Maharashtra', 'country' => 'India', 'pincode' => '411001', 'is_default' => true]);
        $this->actingAs($user)->postJson('/cart/items', ['product_variant_id' => $variant->id, 'quantity' => 1])->assertOk();

        return ['address_id' => $address->id];
    }

    private function razorpayOrder(string $mode, string $status = 'pending', ?string $gatewayOrderId = 'order_old', ?User $user = null): Order
    {
        $order = Order::create([
            'user_id' => ($user ?? User::factory()->create())->id, 'order_number' => 'ORD-'.uniqid(), 'subtotal' => 100, 'discount_amount' => 0, 'shipping_amount' => 0,
            'tax_amount' => 0, 'grand_total' => 100, 'payment_method' => 'razorpay', 'payment_status' => $status, 'order_status' => 'pending',
        ]);
        Payment::create(['order_id' => $order->id, 'payment_method' => 'razorpay', 'amount' => 100, 'status' => $status, 'gateway_order_id' => $gatewayOrderId, 'gateway_mode' => $gatewayOrderId ? $mode : null]);

        return $order;
    }

    public function test_an_ordinary_customer_is_not_offered_test_mode_and_can_still_pay_on_delivery(): void
    {
        $order = $this->readyToOrder(User::factory()->create());

        $this->get('/checkout')->assertOk()->assertDontSee('value="razorpay"', false)->assertSee('value="cod"', false)->assertSee('value="bank_transfer"', false);
        $this->from('/checkout')->post('/checkout', $order + ['payment_method' => 'razorpay'])->assertSessionHasErrors('payment_method');
        $this->assertSame(0, Order::count());

        $this->post('/checkout', $order + ['payment_method' => 'cod'])->assertSessionHasNoErrors();
        $this->assertSame('cod', Order::sole()->payment_method);
    }

    public function test_an_authorised_tester_can_use_test_mode(): void
    {
        Http::fake(['https://api.razorpay.com/v1/orders' => Http::response(['id' => 'order_t'], 200), 'https://api.razorpay.com/*' => Http::response(['items' => []], 200)]);
        $order = $this->readyToOrder(User::factory()->create(['email' => 'tester@cleann.test']));

        $this->get('/checkout')->assertSee('value="razorpay"', false);
        $this->post('/checkout', $order + ['payment_method' => 'razorpay'])->assertSessionHasNoErrors();
        $this->get(route('orders.pay', Order::sole()))->assertOk()->assertSee('checkout.razorpay.com/v1/checkout.js', false);
    }

    public function test_everyone_is_offered_razorpay_in_live_mode(): void
    {
        $this->useSettings('live');
        $this->readyToOrder(User::factory()->create());

        $this->get('/checkout')->assertSee('value="razorpay"', false);
    }

    public function test_an_existing_test_payment_still_settles_but_no_new_attempt_starts(): void
    {
        $paid = $this->razorpayOrder('test', 'pending', 'order_paid');
        $open = $this->razorpayOrder('test', 'pending', 'order_open');
        Http::fake([
            '*/orders/order_paid/payments' => Http::response(['items' => [['id' => 'pay_1', 'order_id' => 'order_paid', 'amount' => 10000, 'currency' => 'INR', 'status' => 'captured']]], 200),
            '*/orders/order_open/payments' => Http::response(['items' => []], 200),
        ]);

        $this->actingAs($paid->user)->get(route('orders.pay', $paid))->assertRedirect(route('orders.show', $paid));
        $this->assertSame('paid', $paid->fresh()->payment_status);

        $this->actingAs($open->user)->get(route('orders.pay', $open))->assertOk()
            ->assertSee('Online payment is not available right now')->assertDontSee('checkout.razorpay.com/v1/checkout.js', false);
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
    }

    public function test_an_unpaid_test_order_can_be_paid_for_real_once_live(): void
    {
        $this->useSettings('live');
        $order = $this->razorpayOrder('test');
        Http::fake(['*/orders/order_old/payments' => Http::response(['items' => []], 200), '*/v1/orders' => Http::response(['id' => 'order_live'], 200)]);

        $this->actingAs($order->user)->get(route('orders.pay', $order))->assertOk()->assertSee('rzp_live_y', false)->assertSee('order_live', false)->assertDontSee('rzp_test_x', false);
        $this->assertSame(['order_live', 'live'], [$order->payment()->value('gateway_order_id'), $order->payment()->value('gateway_mode')]);

        $this->get(route('orders.pay', $order))->assertOk()->assertSee('order_live', false);
        $this->assertCount(1, Http::recorded(fn ($request) => $request->method() === 'POST'), 'One live order, reused on the next visit.');
    }

    public function test_a_live_payment_can_be_finished_after_switching_back_to_test(): void
    {
        $this->useSettings('test');
        $order = $this->razorpayOrder('live', 'pending', 'order_l');
        Http::fake(['*' => Http::response(['items' => []], 200)]);

        $this->actingAs($order->user)->get(route('orders.pay', $order))->assertOk()->assertSee('rzp_live_y', false);
    }

    public function test_a_second_tab_never_replaces_the_razorpay_order_the_first_tab_is_paying(): void
    {
        $order = $this->razorpayOrder('test', 'pending', null);
        Http::fake(['*/v1/orders' => function () use ($order) {
            $order->payment()->update(['gateway_order_id' => 'order_first_tab', 'gateway_mode' => 'test']); // another tab finished first

            return Http::response(['id' => 'order_second_tab'], 200);
        }]);

        $this->assertSame('order_first_tab', app(RazorpayPaymentService::class)->ensureGatewayOrder($order)->gateway_order_id);
    }

    public function test_test_payments_are_not_revenue_anywhere_but_stay_listed(): void
    {
        $customer = User::factory()->create();
        $this->razorpayOrder('test', 'paid', 'order_a', $customer);
        $this->razorpayOrder('live', 'paid', 'order_b', $customer);
        $legacy = $this->razorpayOrder('test', 'paid', 'order_c', $customer); // before modes were recorded: the .env key decides
        $legacy->payment()->update(['gateway_mode' => null]);
        Order::create(['user_id' => $customer->id, 'order_number' => 'COD-1', 'subtotal' => 100, 'discount_amount' => 0, 'shipping_amount' => 0, 'tax_amount' => 0, 'grand_total' => 100, 'payment_method' => 'cod', 'payment_status' => 'paid', 'order_status' => 'confirmed']);

        $this->assertTrue($legacy->fresh()->isRazorpayTestPayment());
        $this->assertEquals(200, Order::revenue()->sum('grand_total'));

        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
        $this->get('/admin/dashboard')->assertOk()->assertViewHas('sales', fn ($sales) => $sales['total_revenue'] === 200.0 && $sales['paid_orders'] === 2);
        $this->get(route('admin.reports.sales.index'))->assertOk()->assertViewHas('metrics', fn ($m) => $m['paid_revenue'] === 200.0 && $m['paid_orders'] === 2 && $m['placed_order_value'] === 200.0);
        $this->get(route('admin.reports.payments.index'))->assertOk()->assertViewHas('metrics', fn ($m) => $m['collected'] === 100.0)
            ->assertViewHas('payments', fn ($payments) => $payments->total() === 3)->assertSee('data-test-payment', false);
        foreach (['admin.reports.products.index', 'admin.reports.coupons.index', 'admin.customers.index', 'admin.sales.orders.index', 'admin.sales.payments.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('admin.sales.orders.print', $legacy))->assertOk()->assertSee('TEST PAYMENT');
    }

    public function test_the_admin_page_says_who_can_use_test_mode(): void
    {
        $this->useSettings('test');
        $this->actingAs(User::factory()->create(['role' => 'superadmin']))->get('/admin/settings/payment-gateway/razorpay')
            ->assertOk()->assertSee('not offered Razorpay until you switch to Live Mode')->assertSee('2 authorised test accounts')->assertDontSee('tester@cleann.test');
    }
}
