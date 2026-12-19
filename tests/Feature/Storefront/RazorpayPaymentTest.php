<?php

namespace Tests\Feature\Storefront;

use App\Models\Address;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Payment\RazorpayPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Auth;
use Tests\Concerns\EnforcesCsrf;
use Tests\TestCase;

class RazorpayPaymentTest extends TestCase
{
    use EnforcesCsrf, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Every Razorpay call in these tests must be faked — never a real request to api.razorpay.com.
        Http::preventStrayRequests();
    }

    private function category(): Category
    {
        return Category::create([
            'name' => 'Fruits',
            'slug' => 'fruits-'.uniqid(),
            'status' => 'active',
        ]);
    }

    private function product(): Product
    {
        return Product::create([
            'category_id' => $this->category()->id,
            'name' => 'Green Apple',
            'slug' => 'green-apple-'.uniqid(),
            'status' => 'active',
            'is_returnable' => false,
            'return_days' => 7,
        ]);
    }

    private function variant(Product $product): ProductVariant
    {
        return $product->variants()->create([
            'variant_name' => 'Variant',
            'enable_tiered_pricing' => false,
            'single_quantity' => 1,
            'single_price' => 100.00,
            'stock_quantity' => 10,
            'low_stock_quantity' => 5,
            'stock_status' => 'in_stock',
            'is_default' => true,
            'status' => 'active',
            'sort_order' => 0,
            'weight' => 1.00,
        ]);
    }

    private function address(User $user): Address
    {
        return Address::create([
            'user_id' => $user->id,
            'type' => 'shipping',
            'name' => 'Jane Doe',
            'phone' => '9876543210',
            'address_line_1' => '221B Baker Street',
            'city' => 'Delhi',
            'state' => 'Delhi',
            'country' => 'India',
            'pincode' => '110001',
            'is_default' => true,
        ]);
    }

    private function configureRazorpay(): void
    {
        config([
            'services.razorpay.key' => 'rzp_test_key',
            'services.razorpay.secret' => 'test_secret',
            'services.razorpay.webhook_secret' => 'test_webhook_secret',
        ]);
    }

    /**
     * Fakes Razorpay's order creation, and its "fetch payment" API reporting a captured payment for exactly the
     * amount we stored (or $paidPaise when given — to simulate an under/over payment).
     */
    private function fakeGatewayOrder(string $gatewayOrderId = 'order_test123', ?int $paidPaise = null, string $currency = 'INR', string $status = 'captured', ?\Closure $orderPayments = null): void
    {
        Http::fake([
            // GET /v1/orders/{id}/payments — the reconcile before the Pay button. Default: nothing paid yet.
            'https://api.razorpay.com/v1/orders/*/payments' => $orderPayments ?? fn () => Http::response(['entity' => 'collection', 'count' => 0, 'items' => []], 200),
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => $gatewayOrderId,
                'amount' => 10000,
                'currency' => 'INR',
            ], 200),
            'https://api.razorpay.com/v1/payments/*' => function ($request) use ($gatewayOrderId, $paidPaise, $currency, $status) {
                $payment = Payment::where('gateway_order_id', $gatewayOrderId)->firstOrFail();

                return Http::response([
                    'id' => basename(parse_url($request->url(), PHP_URL_PATH)),
                    'order_id' => $gatewayOrderId,
                    'amount' => $paidPaise ?? (int) round(((float) $payment->amount) * 100),
                    'currency' => $currency,
                    'status' => $status,
                ], 200);
            },
        ]);
    }

    private function signedVerifyPayload(string $gatewayOrderId, string $paymentId): array
    {
        return [
            'razorpay_payment_id' => $paymentId,
            'razorpay_order_id' => $gatewayOrderId,
            'razorpay_signature' => hash_hmac('sha256', $gatewayOrderId.'|'.$paymentId, 'test_secret'),
        ];
    }

    public function test_verify_marks_paid_only_when_razorpay_reports_the_exact_order_amount(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_exact1');
        $order = $this->placeRazorpayOrder(User::factory()->create());

        $this->post(route('orders.pay.verify', $order), $this->signedVerifyPayload('order_exact1', 'pay_exact1'))
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('success');

        $this->assertSame('paid', $order->fresh()->payment_status);
        Http::assertSent(fn ($request) => $request->method() === 'GET' && str_ends_with($request->url(), '/v1/payments/pay_exact1'));
    }

    public function test_verify_does_not_mark_paid_when_razorpay_reports_a_lower_amount(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_low1', paidPaise: 100); // ₹1
        $order = $this->placeRazorpayOrder(User::factory()->create());

        $this->post(route('orders.pay.verify', $order), $this->signedVerifyPayload('order_low1', 'pay_low1'))
            ->assertSessionHas('error');

        $order->refresh();
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('pending', $order->order_status);
        $this->assertSame('pending', $order->payment->status);
        $this->assertNull($order->payment->paid_at);
        $this->assertStringContainsString('Amount mismatch', $order->payment->failure_reason);
    }

    public function test_verify_does_not_mark_paid_when_razorpay_reports_a_higher_amount(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_high1', paidPaise: 99999999);
        $order = $this->placeRazorpayOrder(User::factory()->create());

        $this->post(route('orders.pay.verify', $order), $this->signedVerifyPayload('order_high1', 'pay_high1'))->assertSessionHas('error');

        $this->assertSame('pending', $order->fresh()->payment_status);
        $this->assertStringContainsString('Amount mismatch', $order->fresh()->payment->failure_reason);
    }

    public function test_verify_does_not_mark_paid_for_the_right_number_in_another_currency(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_usd1', currency: 'USD');
        $order = $this->placeRazorpayOrder(User::factory()->create());

        $this->post(route('orders.pay.verify', $order), $this->signedVerifyPayload('order_usd1', 'pay_usd1'))->assertSessionHas('error');

        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    public function test_browser_supplied_amount_fields_are_ignored(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_tamper1', paidPaise: 100);
        $order = $this->placeRazorpayOrder(User::factory()->create());
        $expected = (int) round(((float) $order->payment->amount) * 100);

        // The browser claims the "right" amount, but Razorpay says ₹1 was paid: Razorpay wins.
        $this->post(route('orders.pay.verify', $order), $this->signedVerifyPayload('order_tamper1', 'pay_tamper1') + ['amount' => $expected, 'currency' => 'INR'])
            ->assertSessionHas('error');

        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    public function test_verify_marks_nothing_paid_when_razorpay_cannot_be_reached(): void
    {
        $this->configureRazorpay();
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response(['id' => 'order_down1', 'amount' => 10000, 'currency' => 'INR'], 200),
            'https://api.razorpay.com/v1/payments/*' => Http::response([], 503),
            'https://api.razorpay.com/v1/orders/*/payments' => Http::response([], 503),
        ]);
        $order = $this->placeRazorpayOrder(User::factory()->create());

        $this->post(route('orders.pay.verify', $order), $this->signedVerifyPayload('order_down1', 'pay_down1'))
            ->assertRedirect(route('orders.show', $order));

        $order->refresh();
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('pending', $order->payment->status);
    }

    public function test_verify_refuses_a_payment_razorpay_reports_as_failed(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_failed1', status: 'failed');
        $order = $this->placeRazorpayOrder(User::factory()->create());

        $this->post(route('orders.pay.verify', $order), $this->signedVerifyPayload('order_failed1', 'pay_failed1'))
            ->assertRedirect(route('orders.pay', $order))
            ->assertSessionHas('error');

        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    /** Places a razorpay order for the given user via a fresh cart + address, returns the Order. */
    private function placeRazorpayOrder(User $user): Order
    {
        $address = $this->address($user);
        $variant = $this->variant($this->product());

        $this->actingAs($user);
        $this->postJson('/cart/items', ['product_variant_id' => $variant->id, 'quantity' => 1]);

        $this->post('/checkout', [
            'address_id' => $address->id,
            'payment_method' => 'razorpay',
        ]);

        return Order::where('user_id', $user->id)->latest()->firstOrFail();
    }

    public function test_placing_a_razorpay_order_creates_gateway_order_and_redirects_to_pay_page(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder();

        $user = User::factory()->create();
        $order = $this->placeRazorpayOrder($user);

        $this->assertSame('razorpay', $order->payment_method);
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('order_test123', $order->payment->gateway_order_id);

        $this->get(route('orders.pay', $order))->assertOk()->assertSee($order->order_number);
    }

    public function test_checkout_still_succeeds_even_if_gateway_order_creation_fails(): void
    {
        $this->configureRazorpay();
        Http::fake(['https://api.razorpay.com/*' => Http::response([], 500)]);

        $user = User::factory()->create();
        $order = $this->placeRazorpayOrder($user);

        $this->assertSame('razorpay', $order->payment_method);
        $this->assertNull($order->payment->gateway_order_id);

        // The pay page retries creating the gateway order lazily and shows
        // a friendly error rather than a crash when that retry also fails.
        $this->get(route('orders.pay', $order))->assertOk()->assertSee('try again', false);
    }

    public function test_customer_cannot_view_another_customers_pay_page(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder();

        $owner = User::factory()->create();
        $order = $this->placeRazorpayOrder($owner);

        $intruder = User::factory()->create();
        $this->actingAs($intruder)->get(route('orders.pay', $order))->assertNotFound();
    }

    public function test_pay_page_404s_for_a_non_razorpay_order(): void
    {
        $user = User::factory()->create();
        $address = $this->address($user);
        $variant = $this->variant($this->product());

        $this->actingAs($user);
        $this->postJson('/cart/items', ['product_variant_id' => $variant->id, 'quantity' => 1]);
        $this->post('/checkout', ['address_id' => $address->id, 'payment_method' => 'cod']);

        $order = Order::where('user_id', $user->id)->latest()->firstOrFail();

        $this->get(route('orders.pay', $order))->assertNotFound();
    }

    public function test_verify_with_valid_signature_marks_payment_captured_and_confirms_order(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_valid123');

        $user = User::factory()->create();
        $order = $this->placeRazorpayOrder($user);

        $paymentId = 'pay_valid123';
        $signature = hash_hmac('sha256', 'order_valid123|'.$paymentId, 'test_secret');

        $response = $this->post(route('orders.pay.verify', $order), [
            'razorpay_payment_id' => $paymentId,
            'razorpay_order_id' => 'order_valid123',
            'razorpay_signature' => $signature,
        ]);

        $response->assertRedirect(route('orders.show', $order));

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->order_status);
        $this->assertSame('paid', $order->payment->status);
        $this->assertSame($paymentId, $order->payment->gateway_payment_id);
        $this->assertNotNull($order->payment->paid_at);
    }

    public function test_verify_is_idempotent_on_duplicate_calls(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_dup123');

        $user = User::factory()->create();
        $order = $this->placeRazorpayOrder($user);

        $paymentId = 'pay_dup123';
        $signature = hash_hmac('sha256', 'order_dup123|'.$paymentId, 'test_secret');
        $payload = [
            'razorpay_payment_id' => $paymentId,
            'razorpay_order_id' => 'order_dup123',
            'razorpay_signature' => $signature,
        ];

        $this->post(route('orders.pay.verify', $order), $payload);
        $firstPaidAt = $order->fresh()->payment->paid_at;

        // A second identical callback (e.g. a duplicated browser retry)
        // must not error, re-decrement anything, or move paid_at.
        $this->post(route('orders.pay.verify', $order), $payload)
            ->assertRedirect(route('orders.show', $order));

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->order_status);
        $this->assertTrue($firstPaidAt->equalTo($order->payment->paid_at));
    }

    public function test_verify_with_invalid_signature_marks_payment_failed(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_bad123');

        $user = User::factory()->create();
        $order = $this->placeRazorpayOrder($user);

        $response = $this->post(route('orders.pay.verify', $order), [
            'razorpay_payment_id' => 'pay_bad123',
            'razorpay_order_id' => 'order_bad123',
            'razorpay_signature' => 'not-a-real-signature',
        ]);

        $response->assertRedirect(route('orders.pay', $order));

        $order->refresh();
        $this->assertSame('failed', $order->payment_status);
        $this->assertSame('failed', $order->payment->status);
        $this->assertSame('pending', $order->order_status);
    }

    public function test_verify_rejects_a_gateway_order_id_that_does_not_match_the_payment(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_real123');

        $user = User::factory()->create();
        $order = $this->placeRazorpayOrder($user);

        $signature = hash_hmac('sha256', 'order_forged123|pay_x', 'test_secret');

        $this->post(route('orders.pay.verify', $order), [
            'razorpay_payment_id' => 'pay_x',
            'razorpay_order_id' => 'order_forged123',
            'razorpay_signature' => $signature,
        ])->assertRedirect(route('orders.pay', $order));

        $order->refresh();
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('pending', $order->payment->status);
    }

    public function test_cancel_records_reason_without_blocking_retry(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder();

        $user = User::factory()->create();
        $order = $this->placeRazorpayOrder($user);

        $this->postJson(route('orders.pay.cancel', $order))->assertOk();

        $order->refresh();
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('pending', $order->payment->status);
        $this->assertNotNull($order->payment->failure_reason);
    }

    public function test_already_paid_order_redirects_away_from_pay_page(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_paid123');

        $user = User::factory()->create();
        $order = $this->placeRazorpayOrder($user);

        $signature = hash_hmac('sha256', 'order_paid123|pay_paid123', 'test_secret');
        $this->post(route('orders.pay.verify', $order), [
            'razorpay_payment_id' => 'pay_paid123',
            'razorpay_order_id' => 'order_paid123',
            'razorpay_signature' => $signature,
        ]);

        $this->get(route('orders.pay', $order))->assertRedirect(route('orders.show', $order));
    }

    public function test_place_order_still_accepts_cod_and_bank_transfer(): void
    {
        $user = User::factory()->create();
        $address = $this->address($user);
        $variant = $this->variant($this->product());

        $this->actingAs($user);
        $this->postJson('/cart/items', ['product_variant_id' => $variant->id, 'quantity' => 1]);

        $response = $this->post('/checkout', ['address_id' => $address->id, 'payment_method' => 'cod']);
        $order = Order::where('user_id', $user->id)->latest()->firstOrFail();

        $response->assertRedirect(route('orders.show', $order));
        $this->assertSame('cod', $order->payment_method);
    }

    /** A Razorpay payment entity for GET /v1/orders/{id}/payments, for the order's stored amount unless overridden. */
    private function orderPaymentsResponse(string $gatewayOrderId, string $paymentId, string $status = 'captured', ?int $paidPaise = null): \Closure
    {
        return function () use ($gatewayOrderId, $paymentId, $status, $paidPaise) {
            $payment = Payment::where('gateway_order_id', $gatewayOrderId)->firstOrFail();

            return Http::response(['entity' => 'collection', 'count' => 1, 'items' => [[
                'id' => $paymentId,
                'entity' => 'payment',
                'order_id' => $gatewayOrderId,
                'amount' => $paidPaise ?? (int) round(((float) $payment->amount) * 100),
                'currency' => 'INR',
                'status' => $status,
                'method' => 'upi',
                'email' => 'jane@example.test',
                'contact' => '+919876543210',
                'vpa' => 'jane@okbank',
            ]]], 200);
        };
    }

    public function test_verify_with_an_authorized_payment_does_not_mark_paid(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_auth1', status: 'authorized');
        $order = $this->placeRazorpayOrder(User::factory()->create());

        $this->post(route('orders.pay.verify', $order), $this->signedVerifyPayload('order_auth1', 'pay_auth1'))
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'confirming your payment'));

        $order->refresh();
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('pending', $order->payment->status);
        $this->assertSame('pending', $order->order_status);
        $this->assertNull($order->payment->paid_at);
    }

    public function test_pay_page_reconciles_an_already_captured_payment_and_redirects(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_recon1', orderPayments: $this->orderPaymentsResponse('order_recon1', 'pay_recon1'));
        $order = $this->placeRazorpayOrder(User::factory()->create());

        $this->get(route('orders.pay', $order))
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->order_status);
        $this->assertSame('pay_recon1', $order->payment->gateway_payment_id);
        Http::assertSent(fn ($request) => $request->method() === 'GET' && str_ends_with($request->url(), '/v1/orders/order_recon1/payments'));

        // Only non-PII gateway fields are kept.
        $meta = json_encode($order->payment->meta);
        $this->assertStringNotContainsString('jane@example.test', $meta);
        $this->assertStringNotContainsString('9876543210', $meta);
        $this->assertStringNotContainsString('jane@okbank', $meta);
        $this->assertSame('upi', $order->payment->meta['method']);
    }

    public function test_pay_page_reconcile_with_a_mismatched_amount_does_not_mark_paid(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_recon2', orderPayments: $this->orderPaymentsResponse('order_recon2', 'pay_recon2', paidPaise: 100));
        $order = $this->placeRazorpayOrder(User::factory()->create());

        $this->get(route('orders.pay', $order))->assertOk()->assertSee('razorpay-pay-button', false);

        $order->refresh();
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('pending', $order->payment->status);
        $this->assertStringContainsString('Amount mismatch', $order->payment->failure_reason);
    }

    public function test_pay_page_reconcile_ignores_an_authorized_payment(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_recon3', orderPayments: $this->orderPaymentsResponse('order_recon3', 'pay_recon3', status: 'authorized'));
        $order = $this->placeRazorpayOrder(User::factory()->create());

        $this->get(route('orders.pay', $order))->assertOk();

        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    public function test_pay_page_renders_normally_when_razorpay_cannot_be_reached_for_reconcile(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_recon4', orderPayments: fn () => Http::response([], 503));
        $order = $this->placeRazorpayOrder(User::factory()->create());

        $this->get(route('orders.pay', $order))->assertOk()->assertSee('razorpay-pay-button', false);

        $order->refresh();
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('pending', $order->payment->status);
    }

    public function test_pay_page_puts_a_upi_block_first_and_exposes_no_secrets(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_ui1');
        $order = $this->placeRazorpayOrder(User::factory()->create());

        $html = $this->get(route('orders.pay', $order))->assertOk()->getContent();

        $this->assertStringContainsString("sequence: ['block.upi']", $html);
        $this->assertStringContainsString("name: 'Pay using UPI'", $html);
        $this->assertStringContainsString("instruments: [{ method: 'upi' }]", $html);
        $this->assertStringContainsString('show_default_blocks: true', $html);
        $this->assertStringContainsString('retry: { enabled: true }', $html);
        $this->assertStringContainsString('order_number: '.json_encode($order->order_number), $html);
        $this->assertStringContainsString("typeof window.Razorpay === 'undefined'", $html);
        $this->assertStringContainsString('rzp_test_key', $html);
        $this->assertStringNotContainsString('test_secret', $html);
        $this->assertStringNotContainsString('test_webhook_secret', $html);
        // No stray </body></html> inside the layout: the footer must not end up after the closed document.
        $closed = strpos($html, '</html>');
        $this->assertTrue($closed === false || $closed > strrpos($html, '<footer'));
    }

    public function test_verify_with_a_second_payment_for_a_paid_order_records_a_duplicate_without_changing_it(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_twice1');
        $order = $this->placeRazorpayOrder(User::factory()->create());

        $this->post(route('orders.pay.verify', $order), $this->signedVerifyPayload('order_twice1', 'pay_first'));
        $paidAt = $order->fresh()->payment->paid_at;

        $this->post(route('orders.pay.verify', $order), $this->signedVerifyPayload('order_twice1', 'pay_second'))
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'refund'));

        $payment = $order->fresh()->payment;
        $this->assertSame('paid', $payment->status);
        $this->assertSame('pay_first', $payment->gateway_payment_id);
        $this->assertTrue($paidAt->equalTo($payment->paid_at));
        $this->assertSame('pay_second', $payment->meta['duplicate_captures'][0]['gateway_payment_id']);
    }

    private function checkoutPageHtml(): string
    {
        $user = User::factory()->create();
        $this->address($user);
        $variant = $this->variant($this->product());
        $this->actingAs($user);
        $this->postJson('/cart/items', ['product_variant_id' => $variant->id, 'quantity' => 1]);

        return $this->get('/checkout')->assertOk()->getContent();
    }

    public function test_checkout_preselects_pay_online_when_razorpay_is_configured(): void
    {
        $this->configureRazorpay();

        $this->assertMatchesRegularExpression('/value="razorpay"\s+checked/', $this->checkoutPageHtml());
    }

    public function test_checkout_preselects_cod_when_razorpay_is_not_configured(): void
    {
        config(['services.razorpay.key' => '', 'services.razorpay.secret' => '']);

        $html = $this->checkoutPageHtml();
        $this->assertMatchesRegularExpression('/value="cod"\s+checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="razorpay"\s+checked/', $html);
    }

    public function test_pay_page_asks_razorpay_at_most_once_per_order_every_30_seconds(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_throttle1', orderPayments: $this->orderPaymentsResponse('order_throttle1', 'pay_t1', 'authorized'));
        $order = $this->placeRazorpayOrder(User::factory()->create());

        $this->get(route('orders.pay', $order))->assertOk();
        $this->get(route('orders.pay', $order))->assertOk();

        $this->assertSame(1, collect(Http::recorded())->filter(fn ($pair) => str_ends_with($pair[0]->url(), '/v1/orders/order_throttle1/payments'))->count());
    }

    public function test_a_capture_for_an_order_paid_without_a_razorpay_id_is_recorded_for_review(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_manual1');
        $order = $this->placeRazorpayOrder(User::factory()->create());
        $order->payment->update(['status' => 'paid', 'gateway_payment_id' => null, 'gateway_order_id' => 'order_manual1']);

        $result = app(RazorpayPaymentService::class)->markCaptured(
            $order->fresh(), 'pay_late', 'order_manual1', null, (int) round($order->payment->amount * 100), 'INR'
        );

        $this->assertSame(RazorpayPaymentService::CAPTURE_DUPLICATE, $result);
        $this->assertSame('pay_late', $order->fresh()->payment->meta['duplicate_captures'][0]['gateway_payment_id']);
        $this->assertNull($order->fresh()->payment->gateway_payment_id);
    }

    // ------------------------------------------------------------------
    // Session expired while Razorpay's result was being posted back (2026-12-04)
    // ------------------------------------------------------------------

    public function test_session_expiry_during_verify_never_shows_a_failure_and_recovers_after_sign_in(): void
    {
        $this->configureRazorpay();
        $customer = User::factory()->create();
        $this->fakeGatewayOrder('order_exp1', orderPayments: $this->orderPaymentsResponse('order_exp1', 'pay_exp1'));
        $order = $this->placeRazorpayOrder($customer);

        // The session ends while the customer is in their UPI app; the browser then posts Razorpay's result.
        $this->enforceCsrf();
        Auth::forgetGuards();
        $this->flushSession();

        $payPage = route('orders.pay', ['order' => $order->id, 'confirming' => 1]);
        $this->post(route('orders.pay.verify', $order), $this->signedVerifyPayload('order_exp1', 'pay_exp1') + ['_token' => 'expired'])
            ->assertRedirect(route('sign-in'))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'do not pay again'));
        $this->assertSame('pending', $order->fresh()->payment_status, 'Nothing is marked paid from the browser alone.');
        $this->assertSame($payPage, $this->app['session']->get('url.intended'));

        // Signing in again returns to the payment page, which asks Razorpay (server side, exact amount) first.
        $this->post('/login', ['email' => $customer->email, 'password' => 'password', '_token' => $this->sessionToken()])
            ->assertRedirect($payPage);
        $this->get($payPage)->assertRedirect(route('orders.show', $order))->assertSessionHas('success');

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(1, Order::where('user_id', $customer->id)->count(), 'No duplicate order.');
        $this->assertSame(1, Payment::where('order_id', $order->id)->count(), 'No duplicate payment.');
    }

    public function test_a_stale_token_on_verify_while_signed_in_shows_the_confirming_notice(): void
    {
        $this->configureRazorpay();
        $customer = User::factory()->create();
        $this->fakeGatewayOrder('order_exp2');   // Razorpay has not captured anything yet
        $order = $this->placeRazorpayOrder($customer);

        $this->enforceCsrf();
        $this->get(route('orders.show', $order));   // live session
        $payPage = route('orders.pay', ['order' => $order->id, 'confirming' => 1]);

        $this->post(route('orders.pay.verify', $order), $this->signedVerifyPayload('order_exp2', 'pay_exp2') + ['_token' => 'stale'])
            ->assertRedirect($payPage);

        $this->get($payPage)->assertOk()->assertSee('We are still confirming your last payment')->assertSee('please do not pay again');
        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    public function test_another_customer_cannot_open_the_payment_page_after_signing_in(): void
    {
        $this->configureRazorpay();
        $this->fakeGatewayOrder('order_exp3');
        $order = $this->placeRazorpayOrder(User::factory()->create());

        $this->actingAs(User::factory()->create(), 'web');

        $this->get(route('orders.pay', ['order' => $order->id, 'confirming' => 1]))->assertNotFound();
        $this->get(route('orders.show', $order))->assertNotFound();
    }
}
