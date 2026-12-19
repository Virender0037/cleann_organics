<?php

namespace Tests\Feature\Admin;

use App\Models\Address;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGatewayAudit;
use App\Models\PaymentGatewaySetting;
use App\Models\Product;
use App\Models\User;
use App\Services\Payment\RazorpayConfig;
use App\Services\Payment\RazorpayPaymentService;
use App\Services\Payment\RazorpayService;
use App\Services\Storefront\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Admin → Settings → Payment Gateway → Razorpay (2026-12-04). All Razorpay HTTP is faked: no real API call, order
 * or payment.
 */
class RazorpayGatewaySettingsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/settings/payment-gateway/razorpay';

    private const TEST = ['test_key_id' => 'rzp_test_AbCdEf123456', 'test_key_secret' => 'test-secret-value-1', 'test_webhook_secret' => 'test-webhook-secret-1'];

    private const LIVE = ['live_key_id' => 'rzp_live_ZyXwVu987654', 'live_key_secret' => 'live-secret-value-1', 'live_webhook_secret' => 'live-webhook-secret-1'];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.razorpay.key' => null, 'services.razorpay.secret' => null, 'services.razorpay.webhook_secret' => null]);
        $this->admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active']);
    }

    private function revision(): int
    {
        return (int) (PaymentGatewaySetting::where('gateway', 'razorpay')->value('revision') ?? 0);
    }

    private function settings(): PaymentGatewaySetting
    {
        return PaymentGatewaySetting::where('gateway', 'razorpay')->firstOrFail();
    }

    private function saveCredentials(array $values)
    {
        return $this->actingAs($this->admin)->put(self::URL, $values + ['revision' => $this->revision()]);
    }

    private function configured(string $mode = 'test', bool $enabled = true): void
    {
        $this->saveCredentials(self::TEST + self::LIVE + ['current_password' => 'password'])->assertSessionHasNoErrors();
        $settings = $this->settings();
        $settings->forceFill(['mode' => $mode, 'enabled' => $enabled])->save();
        app(RazorpayConfig::class)->refresh();
    }

    private function customerOrder(string $mode, string $gatewayOrderId): Order
    {
        $user = User::factory()->create();
        $order = Order::create([
            'user_id' => $user->id, 'order_number' => 'ORD-'.uniqid(), 'subtotal' => 100, 'discount_amount' => 0,
            'shipping_amount' => 0, 'tax_amount' => 0, 'grand_total' => 100, 'payment_method' => 'razorpay',
            'payment_status' => 'pending', 'order_status' => 'pending',
        ]);
        Payment::create([
            'order_id' => $order->id, 'payment_method' => 'razorpay', 'amount' => 100, 'status' => 'pending',
            'gateway_order_id' => $gatewayOrderId, 'gateway_mode' => $mode,
        ]);

        return $order;
    }

    // ---------------- access ----------------

    public function test_only_a_signed_in_superadmin_can_open_or_change_it(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $this->get(self::URL)->assertRedirect('/admin/login');
        $this->actingAs($customer)->get(self::URL)->assertRedirect('/admin/login');
        $this->actingAs($customer)->put(self::URL, self::TEST + ['revision' => 0])->assertRedirect('/admin/login');
        $this->assertSame(0, PaymentGatewaySetting::count());

        $this->actingAs($this->admin)->get(self::URL)->assertOk()->assertSee('Payment Gateway — Razorpay');
    }

    // ---------------- storage ----------------

    public function test_secrets_are_encrypted_at_rest_masked_on_screen_and_never_audited(): void
    {
        $this->saveCredentials(self::TEST)->assertRedirect(self::URL)->assertSessionHasNoErrors();

        $raw = DB::table('payment_gateway_settings')->first();
        $this->assertNotSame(self::TEST['test_key_secret'], $raw->test_key_secret);
        $this->assertStringNotContainsString(self::TEST['test_key_secret'], (string) $raw->test_key_secret);
        $this->assertSame(self::TEST['test_key_secret'], $this->settings()->test_key_secret);

        $page = $this->actingAs($this->admin)->get(self::URL)->assertOk();
        $page->assertDontSee(self::TEST['test_key_secret'])->assertDontSee(self::TEST['test_webhook_secret'])
            ->assertDontSee(self::TEST['test_key_id'])->assertSee('rzp_test_••••3456');

        $audit = PaymentGatewayAudit::where('action', 'credentials_saved')->sole();
        $this->assertSame($this->admin->id, $audit->user_id);
        $json = json_encode($audit->details);
        $this->assertStringNotContainsString('test-secret-value-1', $json);
        $this->assertStringNotContainsString('test-webhook-secret-1', $json);
        $this->assertSame('replaced', $audit->details['test_key_secret']);
        $this->assertArrayNotHasKey('test_key_secret', $this->settings()->toArray(), 'Hidden from array/JSON output.');
    }

    public function test_blank_secret_fields_keep_the_saved_secrets(): void
    {
        $this->saveCredentials(self::TEST);
        $this->saveCredentials(['test_key_id' => 'rzp_test_NewKey999999', 'test_key_secret' => '', 'test_webhook_secret' => ''])
            ->assertSessionHasNoErrors();

        $settings = $this->settings();
        $this->assertSame('rzp_test_NewKey999999', $settings->test_key_id);
        $this->assertSame(self::TEST['test_key_secret'], $settings->test_key_secret);
        $this->assertSame(self::TEST['test_webhook_secret'], $settings->test_webhook_secret);
    }

    public function test_key_prefixes_must_match_their_mode(): void
    {
        $this->saveCredentials(['test_key_id' => 'rzp_live_ZyXwVu987654'])->assertSessionHasErrors('test_key_id');
        $this->saveCredentials(['live_key_id' => 'rzp_test_AbCdEf123456', 'current_password' => 'password'])->assertSessionHasErrors('live_key_id');
        $this->saveCredentials(['test_key_id' => 'not-a-key'])->assertSessionHasErrors('test_key_id');
    }

    public function test_changing_live_credentials_needs_the_admin_password(): void
    {
        $this->saveCredentials(self::LIVE)->assertSessionHasErrors('current_password');
        $this->saveCredentials(self::LIVE + ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertNull(PaymentGatewaySetting::first()?->live_key_id);

        $this->saveCredentials(self::LIVE + ['current_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame(self::LIVE['live_key_id'], $this->settings()->live_key_id);
    }

    public function test_a_stale_form_cannot_overwrite_a_newer_save(): void
    {
        $this->saveCredentials(self::TEST);
        $stale = 0;

        $this->actingAs($this->admin)->put(self::URL, ['test_key_id' => 'rzp_test_Stale0000000', 'revision' => $stale])
            ->assertSessionHasErrors('revision');
        $this->assertSame(self::TEST['test_key_id'], $this->settings()->test_key_id);
    }

    // ---------------- on/off and modes ----------------

    public function test_enabling_needs_complete_credentials_and_live_needs_confirmation_and_password(): void
    {
        $this->saveCredentials(['test_key_id' => self::TEST['test_key_id'], 'test_key_secret' => 'only-the-secret']);
        $this->actingAs($this->admin)->post(self::URL.'/enable', ['revision' => $this->revision()])->assertSessionHasErrors('revision');
        $this->assertFalse($this->settings()->enabled);

        $this->saveCredentials(self::TEST + self::LIVE + ['current_password' => 'password']);
        $this->actingAs($this->admin)->post(self::URL.'/enable', ['revision' => $this->revision()])->assertSessionHasNoErrors();
        $this->assertTrue($this->settings()->enabled);

        // To Live: confirmation and password both required.
        $this->actingAs($this->admin)->post(self::URL.'/mode', ['revision' => $this->revision(), 'mode' => 'live', 'current_password' => 'password'])
            ->assertSessionHasErrors('confirm_live');
        $this->actingAs($this->admin)->post(self::URL.'/mode', ['revision' => $this->revision(), 'mode' => 'live', 'confirm_live' => 1])
            ->assertSessionHasErrors('current_password');
        $this->assertSame('test', $this->settings()->mode);

        $this->actingAs($this->admin)->post(self::URL.'/mode', ['revision' => $this->revision(), 'mode' => 'live', 'confirm_live' => 1, 'current_password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertSame('live', $this->settings()->mode);
        $this->actingAs($this->admin)->get(self::URL)->assertSee('LIVE MODE.');
    }

    public function test_switching_mode_keeps_both_sets_of_credentials(): void
    {
        $this->configured('test');

        $this->actingAs($this->admin)->post(self::URL.'/mode', ['revision' => $this->revision(), 'mode' => 'live', 'confirm_live' => 1, 'current_password' => 'password']);
        $this->actingAs($this->admin)->post(self::URL.'/mode', ['revision' => $this->revision(), 'mode' => 'test']);

        $settings = $this->settings();
        $this->assertSame('test', $settings->mode);
        foreach (self::TEST + self::LIVE as $field => $value) {
            $this->assertSame($value, $settings->{$field}, $field);
        }
        $this->assertSame(['credentials_saved', 'mode_changed', 'mode_changed'], PaymentGatewayAudit::orderBy('id')->pluck('action')->all());
    }

    public function test_disabling_removes_razorpay_from_checkout_and_keeps_cod(): void
    {
        $this->configured('test', enabled: true);
        $this->actingAs($this->admin)->post(self::URL.'/disable', ['revision' => $this->revision()])->assertSessionHasNoErrors();
        app(RazorpayConfig::class)->refresh();

        $this->assertFalse(app(RazorpayService::class)->isConfigured());

        $customer = User::factory()->create();
        $category = Category::create(['name' => 'C', 'slug' => 'c-'.uniqid(), 'status' => 'active']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'P', 'slug' => 'p-'.uniqid(), 'status' => 'active', 'is_returnable' => false, 'return_days' => 7]);
        $variant = $product->variants()->create(['variant_name' => 'V', 'enable_tiered_pricing' => false, 'single_quantity' => 1, 'single_price' => 500, 'stock_quantity' => 5, 'low_stock_quantity' => 1, 'stock_status' => 'in_stock', 'is_default' => true, 'status' => 'active', 'sort_order' => 0]);
        $address = Address::create(['user_id' => $customer->id, 'type' => 'shipping', 'name' => 'A', 'phone' => '9876543210', 'address_line_1' => 'X', 'city' => 'Delhi', 'state' => 'Delhi', 'country' => 'India', 'pincode' => '110001', 'is_default' => true]);

        $this->actingAs($customer, 'web');
        $this->postJson('/cart/items', ['product_variant_id' => $variant->id, 'quantity' => 1]);
        $this->get('/checkout')->assertOk()->assertDontSee('value="razorpay"', false)->assertSee('value="cod"', false);

        $this->post('/checkout', ['address_id' => $address->id, 'payment_method' => 'razorpay'])->assertSessionHasErrors('payment_method');
        $this->assertSame(0, Order::count());

        $this->post('/checkout', ['address_id' => $address->id, 'payment_method' => 'cod'])->assertSessionHasNoErrors();
        $this->assertSame(1, Order::where('payment_method', 'cod')->count());
    }

    public function test_a_saved_off_switch_is_not_overridden_by_env_credentials(): void
    {
        config(['services.razorpay.key' => 'rzp_test_FromEnv00000', 'services.razorpay.secret' => 'env-secret', 'services.razorpay.webhook_secret' => 'env-hook']);
        app(RazorpayConfig::class)->refresh();
        $this->assertTrue(app(RazorpayService::class)->isConfigured(), 'No saved row: .env behaves as before.');

        PaymentGatewaySetting::create(['gateway' => 'razorpay', 'enabled' => false, 'mode' => 'test']);
        app(RazorpayConfig::class)->refresh();

        $this->assertFalse(app(RazorpayService::class)->isConfigured());
    }

    public function test_the_first_save_takes_over_env_credentials_and_keeps_razorpay_on(): void
    {
        config(['services.razorpay.key' => 'rzp_test_FromEnv00000', 'services.razorpay.secret' => 'env-secret-123', 'services.razorpay.webhook_secret' => 'env-hook-123']);

        $this->saveCredentials(['live_key_id' => self::LIVE['live_key_id'], 'current_password' => 'password'])->assertSessionHasNoErrors();

        $settings = $this->settings();
        $this->assertTrue($settings->enabled);
        $this->assertSame('test', $settings->mode);
        $this->assertSame('rzp_test_FromEnv00000', $settings->test_key_id);
        $this->assertSame('env-secret-123', $settings->test_key_secret);
    }

    // ---------------- connection test ----------------

    public function test_connection_test_is_read_only_and_records_the_result(): void
    {
        $this->saveCredentials(self::TEST);
        Http::fake(['https://api.razorpay.com/v1/payments*' => Http::response(['entity' => 'collection', 'count' => 0, 'items' => []], 200)]);

        $this->actingAs($this->admin)->post(self::URL.'/test', ['mode' => 'test'])->assertSessionHas('success');

        $settings = $this->settings();
        $this->assertSame('connected', $settings->connection_status);
        $this->assertNotNull($settings->last_checked_at);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->method() === 'GET' && str_starts_with($request->url(), 'https://api.razorpay.com/v1/payments'));
    }

    public function test_connection_test_reports_rejected_credentials_without_leaking_them(): void
    {
        $this->saveCredentials(self::TEST);
        Http::fake(['https://api.razorpay.com/*' => Http::response(['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'Authentication failed']], 401)]);

        $response = $this->actingAs($this->admin)->post(self::URL.'/test', ['mode' => 'test']);

        $response->assertSessionHas('error', 'Razorpay rejected the Test Key ID / Key Secret (authentication failed).');
        $this->assertSame('failed', $this->settings()->connection_status);
        $this->assertStringNotContainsString('test-secret-value-1', (string) $this->settings()->connection_message);
    }

    // ---------------- pending payments across mode changes / rotation ----------------

    public function test_a_test_payment_started_before_switching_to_live_is_verified_with_test_credentials(): void
    {
        $this->configured('test');
        $order = $this->customerOrder('test', 'order_pend1');

        $this->actingAs($this->admin)->post(self::URL.'/mode', ['revision' => $this->revision(), 'mode' => 'live', 'confirm_live' => 1, 'current_password' => 'password']);

        Http::fake(['https://api.razorpay.com/v1/payments/pay_pend1' => Http::response(['id' => 'pay_pend1', 'order_id' => 'order_pend1', 'amount' => 10000, 'currency' => 'INR', 'status' => 'captured'], 200)]);

        $this->actingAs($order->user, 'web')->post(route('orders.pay.verify', $order), [
            'razorpay_payment_id' => 'pay_pend1',
            'razorpay_order_id' => 'order_pend1',
            'razorpay_signature' => hash_hmac('sha256', 'order_pend1|pay_pend1', self::TEST['test_key_secret']),
        ])->assertRedirect(route('orders.show', $order));

        $this->assertSame('paid', $order->fresh()->payment_status);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Basic '.base64_encode(self::TEST['test_key_id'].':'.self::TEST['test_key_secret'])));
    }

    public function test_webhooks_settle_only_payments_of_their_own_mode(): void
    {
        $this->configured('live');
        $testOrder = $this->customerOrder('test', 'order_wh_test');

        $payload = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => [
            'id' => 'pay_wh1', 'order_id' => 'order_wh_test', 'amount' => 10000, 'currency' => 'INR', 'status' => 'captured',
        ]]]]);

        // Signed with the LIVE webhook secret: may not settle a TEST payment.
        $this->call('POST', '/api/webhooks/razorpay', [], [], [], ['HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $payload, self::LIVE['live_webhook_secret']), 'CONTENT_TYPE' => 'application/json'], $payload)
            ->assertOk()->assertJson(['message' => 'ignored']);
        $this->assertSame('pending', $testOrder->fresh()->payment_status);

        // Signed with the TEST webhook secret (still saved after switching to Live): settles it.
        $this->call('POST', '/api/webhooks/razorpay', [], [], [], ['HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $payload, self::TEST['test_webhook_secret']), 'CONTENT_TYPE' => 'application/json'], $payload)
            ->assertOk()->assertJson(['message' => 'ok']);
        $this->assertSame('paid', $testOrder->fresh()->payment_status);

        // An unknown signature is still rejected.
        $this->call('POST', '/api/webhooks/razorpay', [], [], [], ['HTTP_X_RAZORPAY_SIGNATURE' => 'forged', 'CONTENT_TYPE' => 'application/json'], $payload)
            ->assertStatus(400);
    }

    public function test_a_payment_signed_with_the_key_secret_just_replaced_still_verifies(): void
    {
        $this->configured('test');
        $order = $this->customerOrder('test', 'order_rot1');

        $this->saveCredentials(['test_key_secret' => 'rotated-secret-2'])->assertSessionHasNoErrors();
        $this->assertSame(self::TEST['test_key_secret'], $this->settings()->test_previous_key_secret);
        app(RazorpayConfig::class)->refresh();

        $service = app(RazorpayService::class);
        $this->assertTrue($service->verifyPaymentSignature('order_rot1', 'pay_rot1', hash_hmac('sha256', 'order_rot1|pay_rot1', self::TEST['test_key_secret']), 'test'));
        $this->assertTrue($service->verifyPaymentSignature('order_rot1', 'pay_rot1', hash_hmac('sha256', 'order_rot1|pay_rot1', 'rotated-secret-2'), 'test'));
        $this->assertFalse($service->verifyPaymentSignature('order_rot1', 'pay_rot1', hash_hmac('sha256', 'order_rot1|pay_rot1', 'something-else'), 'test'));
        $this->assertNotNull($order);
    }

    public function test_while_off_the_pay_page_starts_no_payment_but_still_reconciles_a_captured_one(): void
    {
        $this->configured('test', enabled: false);
        $order = $this->customerOrder('test', 'order_off1');

        Http::fake(['https://api.razorpay.com/v1/orders/order_off1/payments' => Http::response(['items' => [[
            'id' => 'pay_off1', 'order_id' => 'order_off1', 'amount' => 10000, 'currency' => 'INR', 'status' => 'captured',
        ]]], 200)]);

        $this->actingAs($order->user, 'web')->get(route('orders.pay', $order))->assertRedirect(route('orders.show', $order));
        $this->assertSame('paid', $order->fresh()->payment_status);
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');

        $unpaid = $this->customerOrder('test', 'order_off2');
        Http::fake(['https://api.razorpay.com/*' => Http::response(['items' => []], 200)]);
        $this->actingAs($unpaid->user, 'web')->get(route('orders.pay', $unpaid))
            ->assertOk()->assertSee('Online payment is not available right now')->assertDontSee('checkout.razorpay.com/v1/checkout.js');
    }

    public function test_an_order_paid_in_test_mode_can_never_be_shipped(): void
    {
        $order = $this->customerOrder('test', 'order_ship1');
        $order->forceFill(['payment_status' => 'paid', 'order_status' => 'confirmed'])->save();
        $order->payment->forceFill(['status' => 'paid'])->save();

        $this->assertStringContainsString('Test Mode', (string) $order->fresh()->fulfilmentBlockedReason());

        $live = $this->customerOrder('live', 'order_ship2');
        $live->forceFill(['payment_status' => 'paid', 'order_status' => 'confirmed'])->save();
        $this->assertNull($live->fresh()->fulfilmentBlockedReason());
    }

    // ---------------- payments from before modes were recorded, unreadable secrets ----------------

    public function test_an_older_payment_without_a_mode_belongs_to_the_env_key_it_was_made_with(): void
    {
        $this->configured('live');
        $order = $this->customerOrder('test', 'order_legacy1');
        $order->payment->forceFill(['gateway_mode' => null, 'status' => 'paid'])->save();
        $order->forceFill(['payment_status' => 'paid', 'order_status' => 'confirmed'])->save();

        config(['services.razorpay.key' => 'rzp_test_FromEnv00000']);
        $this->assertTrue($order->fresh()->isRazorpayTestPayment());
        $this->assertStringContainsString('Test Mode', $order->fresh()->fulfilmentBlockedReason());

        config(['services.razorpay.key' => 'rzp_live_FromEnv00000']);
        $this->assertFalse($order->fresh()->isRazorpayTestPayment());
        $this->assertNull($order->fresh()->fulfilmentBlockedReason());
    }

    public function test_capturing_an_older_payment_records_its_mode_for_good(): void
    {
        $this->configured('live');
        config(['services.razorpay.key' => 'rzp_test_FromEnv00000']);
        $order = $this->customerOrder('test', 'order_legacy2');
        $order->payment->forceFill(['gateway_mode' => null])->save();

        app(RazorpayPaymentService::class)->markCaptured($order->fresh(), 'pay_legacy2', 'order_legacy2', null, 10000, 'INR');
        config(['services.razorpay.key' => null]); // the .env key is removed later

        $this->assertSame('test', $order->payment()->first()->gateway_mode);
        $this->assertNotNull($order->fresh()->fulfilmentBlockedReason());
    }

    public function test_unreadable_secrets_switch_razorpay_off_instead_of_breaking_checkout_and_can_be_replaced(): void
    {
        $this->configured('test');
        DB::table('payment_gateway_settings')->update(['test_key_secret' => 'not-decryptable', 'test_webhook_secret' => 'not-decryptable']); // APP_KEY changed
        app(RazorpayConfig::class)->refresh();

        $this->assertSame(['cod', 'bank_transfer'], app(CheckoutService::class)->availablePaymentMethods());
        $this->postJson('/api/webhooks/razorpay', ['event' => 'payment.captured'], ['X-Razorpay-Signature' => 'x'])->assertStatus(400);
        $this->actingAs($this->admin)->get(self::URL)->assertOk();

        $this->saveCredentials(self::TEST)->assertSessionHasNoErrors();
        $this->assertSame(self::TEST['test_key_secret'], $this->settings()->test_key_secret);
        app(RazorpayConfig::class)->refresh();
        $this->assertTrue(app(RazorpayService::class)->isConfigured());
    }
}
