<?php

namespace Tests\Feature\Orders;

use App\Mail\TransactionalMail;
use App\Models\Address;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\StockMovement;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Orders\CancellationService;
use App\Services\Orders\UnpaidOrders;
use App\Services\Payment\RazorpayPaymentService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** Unpaid online orders give their stock back, once, and only after Razorpay said that nothing was paid. */
class UnpaidOrderTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    /** What the fake Razorpay answers about attempts: a list of payments, or an HTTP status for "no answer". */
    private array|int $attempts = [];

    private int $asked = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.razorpay.com/v1/orders/*/payments' => function () {
                $this->asked++;

                return is_int($this->attempts) ? Http::response([], $this->attempts) : Http::response(['items' => $this->attempts]);
            },
            'https://api.razorpay.com/v1/orders' => fn ($request) => Http::response(['id' => 'order_new', 'amount' => $request['amount'], 'currency' => 'INR']),
        ]);
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.shop.example', 'mail.from.address' => 'care@shop.example']);
    }

    private function overdue(array $with = [], int $minutes = 1): Order
    {
        $order = $this->razorpayOrder(500, 'live', $with + ['paid' => false, 'order_status' => 'pending', 'confirmed_at' => null, 'payment_expires_at' => now()->subMinutes($minutes)]);
        $order->payment->update(['gateway_payment_id' => null]);
        $variant = $order->items->first()->variant;
        DB::table('product_variants')->where('id', $variant->id)->update(['stock_quantity' => 9]); // one unit is in this order

        return $order;
    }

    private function stock(Order $order): int
    {
        return ProductVariant::withTrashed()->find($order->items->first()->product_variant_id)->stock_quantity;
    }

    private function capture(Order $order, string $id = 'pay_late', int $paise = 50000): string
    {
        return app(RazorpayPaymentService::class)->markCaptured($order, $id, $order->payment->gateway_order_id, null, $paise, 'INR');
    }

    private function sweep(): void
    {
        $this->artisan('orders:expire-unpaid')->assertSuccessful();
    }

    public function test_an_online_order_reserves_stock_and_gets_a_deadline_and_other_methods_do_not(): void
    {
        config(['services.razorpay.key' => 'rzp_live_KEY', 'services.razorpay.secret' => 'secret', 'services.razorpay.webhook_secret' => 'hook']);
        $this->freezeSecond();
        $this->policy(['unpaid_minutes' => '45']);

        foreach (['razorpay' => 45, 'cod' => null] as $method => $minutes) {
            $variant = $this->variant(5);
            $user = $this->admin();
            $address = Address::forceCreate(['user_id' => $user->id, 'type' => 'shipping', 'name' => 'A', 'phone' => '9999999999', 'address_line_1' => 'x', 'city' => 'Delhi', 'state' => 'Delhi', 'country' => 'India', 'pincode' => '110001', 'is_default' => true]);
            Cart::firstOrCreate(['user_id' => $user->id])->items()->create(['product_variant_id' => $variant->id, 'product_id' => $variant->product_id, 'quantity' => 2, 'unit_price' => 100, 'total_price' => 200]);
            $this->actingAs($user)->post(route('checkout.store'), ['address_id' => $address->id, 'payment_method' => $method])->assertSessionHasNoErrors();
            $order = Order::latest('id')->first();
            $this->assertSame([$method, 3], [$order->payment_method, $variant->fresh()->stock_quantity]);
            $this->assertEquals($minutes ? now()->addMinutes($minutes) : null, $order->payment_expires_at);
        }

        $this->policy(['unpaid_release' => '0']);
        $this->assertNull(app(UnpaidOrders::class)->deadline());
        $this->policy(['unpaid_release' => '1', 'unpaid_minutes' => '0']);
        $this->assertSame(10, app(UnpaidOrders::class)->minutes(), 'A broken setting never means "at once".');
    }

    public function test_an_unpaid_order_expires_once_with_a_movement_and_keeps_its_records(): void
    {
        $order = $this->overdue();
        $this->attempts = [['id' => 'pay_x', 'status' => 'failed']];
        $this->sweep();
        $fresh = $order->fresh();
        $this->assertSame(['cancelled', 'pending', 10], [$fresh->order_status, $fresh->payment_status, $this->stock($order)]);
        $this->assertTrue($fresh->isExpired());
        $movement = StockMovement::where('order_id', $order->id)->sole();
        $this->assertSame(['expiry', 1, 'system'], [$movement->type, $movement->change, $movement->source]);
        $this->assertStringContainsString($order->order_number, $movement->reason);
        $this->assertSame($order->payment->gateway_order_id, $fresh->payment->gateway_order_id);
        $this->assertContains('Not paid in time, items back in stock', array_column($fresh->history(), 'text'));
        $this->assertNotContains('Order cancelled', array_column($fresh->history(), 'text'));

        $this->sweep();
        app(UnpaidOrders::class)->settle($order, $this->admin(), 'again and again');
        $this->assertSame([10, 1], [$this->stock($order), StockMovement::where('order_id', $order->id)->count()]);
        Mail::assertNothingSent();
    }

    public function test_nothing_is_released_while_there_is_time_or_for_other_payment_methods(): void
    {
        $early = $this->overdue(minutes: -5);
        $old = $this->overdue(['payment_expires_at' => null]);
        $others = array_map(fn ($method) => $this->orderOf([[$this->variant(9), 1]], ['payment_method' => $method, 'paid' => false, 'order_status' => 'pending', 'payment_expires_at' => now()->subDay()]), ['cod', 'bank_transfer', 'manual_upi']);
        $this->sweep();

        foreach ([$early, $old, ...$others] as $order) {
            $this->assertSame(['pending', 9], [$order->fresh()->order_status, $this->stock($order)]);
        }

        $this->assertSame(0, $this->asked);
        $this->assertSame(UnpaidOrders::SKIPPED, app(UnpaidOrders::class)->settle($early, $this->admin(), 'too early for that'));
    }

    public function test_a_captured_payment_is_recorded_instead_of_released(): void
    {
        $order = $this->overdue();
        $this->attempts = [['id' => 'pay_1', 'order_id' => $order->payment->gateway_order_id, 'status' => 'captured', 'amount' => 50000, 'currency' => 'INR']];
        $this->sweep();
        $this->assertSame(['confirmed', 'paid', 9], [$order->fresh()->order_status, $order->fresh()->payment_status, $this->stock($order)]);
    }

    public function test_a_captured_wrong_amount_is_kept_and_cannot_be_released_by_hand(): void
    {
        $order = $this->overdue();
        $this->attempts = [['id' => 'pay_1', 'order_id' => $order->payment->gateway_order_id, 'status' => 'captured', 'amount' => 100, 'currency' => 'INR']];
        $this->sweep();
        $this->assertSame(UnpaidOrders::KEPT, app(UnpaidOrders::class)->settle($order, $this->admin(), 'please release it'));
        $this->assertSame(['pending', 'pending', 9], [$order->fresh()->order_status, $order->fresh()->payment_status, $this->stock($order)]);
    }

    public function test_unclear_answers_keep_the_order_until_they_are_clear(): void
    {
        foreach ([[['status' => 'created']], [['status' => 'failed'], ['status' => 'authorized']], [['status' => 'refunded']], [['status' => 'something_new']], [[]], 500, 401] as $answer) {
            $order = $this->overdue();
            $this->attempts = $answer;
            $this->sweep();
            $this->assertSame(['pending', 9], [$order->fresh()->order_status, $this->stock($order)], json_encode($answer));
            $this->assertNotNull($order->fresh()->payment_review);

            $this->attempts = [];
            $this->sweep();
            $this->assertSame('pending', $order->fresh()->order_status, 'Not asked again within ten minutes.');
            $this->travel(11)->minutes();
            $this->sweep();
            $this->assertSame(['cancelled', 10, null], [$order->fresh()->order_status, $this->stock($order), $order->fresh()->payment_review]);
        }
    }

    public function test_an_answer_without_a_list_is_not_taken_for_unpaid(): void
    {
        $order = $this->overdue();
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['message' => 'maintenance'])]);
        $this->sweep();
        $this->assertSame(['pending', 9], [$order->fresh()->order_status, $this->stock($order)]);
    }

    public function test_razorpay_being_down_is_noticed_after_three_orders(): void
    {
        $orders = array_map(fn () => $this->overdue(), range(1, 6));
        $this->attempts = 503;
        $this->sweep();
        $this->assertSame(3, $this->asked);
        $this->assertSame(6, Order::whereKey(array_column($orders, 'id'))->where('order_status', 'pending')->count());
    }

    public function test_an_order_that_never_reached_razorpay_expires_without_asking(): void
    {
        $order = $this->overdue();
        $order->payment->update(['gateway_order_id' => null]);
        $this->sweep();
        $this->assertSame(['cancelled', 0], [$order->fresh()->order_status, $this->asked]);
    }

    public function test_a_voucher_is_usable_again(): void
    {
        $coupon = Coupon::create(['code' => 'ONCE', 'type' => 'fixed', 'value' => 50, 'usage_limit' => 1, 'used_count' => 1, 'status' => 'active', 'start_date' => now()->subDay(), 'end_date' => now()->addDay()]);
        $order = $this->overdue(['coupon_id' => $coupon->id]);
        $this->sweep();
        $this->assertSame(0, (int) $coupon->fresh()->used_count);
        $this->capture($order);
        $this->assertSame(1, (int) $coupon->fresh()->used_count);
    }

    public function test_a_late_payment_reopens_the_order_if_its_items_are_still_there(): void
    {
        foreach (['order_placed', 'payment_received', 'order_cancelled', 'payment_failed'] as $type) {
            app(NotificationTemplates::class)->save($type, ['enabled' => '1']);
        }

        $order = $this->overdue();
        $this->sweep();
        $this->assertSame(RazorpayPaymentService::CAPTURE_OK, $this->capture($order));
        $this->assertSame(RazorpayPaymentService::CAPTURE_ALREADY_PAID, $this->capture($order));
        $fresh = $order->fresh();
        $this->assertSame(['confirmed', 'paid', 9, null], [$fresh->order_status, $fresh->payment_status, $this->stock($order), $fresh->cancelled_at]);
        $this->assertFalse($fresh->isExpired());
        $this->assertDatabaseCount('refunds', 0);
        $this->assertEqualsCanonicalizing(['order_placed', 'payment_received'], DB::table('email_deliveries')->pluck('type')->all());
        $this->assertContains('Not paid in time, items back in stock', array_column($fresh->history(), 'text'));
    }

    public function test_a_late_payment_for_sold_items_waits_for_a_refund_decision(): void
    {
        foreach (['order_placed', 'payment_received', 'payment_failed'] as $type) {
            app(NotificationTemplates::class)->save($type, ['enabled' => '1']);
        }

        $order = $this->overdue();
        $this->sweep();
        ProductVariant::find($order->items->first()->product_variant_id)->update(['stock_quantity' => 0]);
        app(RazorpayPaymentService::class)->markFailed($order, 'First try failed.');
        $this->capture($order);
        $this->assertSame(['cancelled', 'paid', 0], [$order->fresh()->order_status, $order->fresh()->payment_status, $this->stock($order)]);
        $this->assertSame([50000, Refund::PENDING, 'late_payment'], [Refund::sole()->amount_paise, Refund::sole()->status, Refund::sole()->source]);
        $this->assertSame(['payment_received'], DB::table('email_deliveries')->pluck('type')->all(), 'Neither "try again" nor "order received".');
    }

    public function test_a_lost_late_payment_is_found_by_the_scheduler(): void
    {
        $order = $this->overdue();
        $this->sweep();
        $this->attempts = [['id' => 'pay_9', 'order_id' => $order->payment->gateway_order_id, 'status' => 'captured', 'amount' => 50000, 'currency' => 'INR']];
        $this->travel(61)->minutes();
        $this->sweep();
        $this->assertSame(['confirmed', 'paid'], [$order->fresh()->order_status, $order->fresh()->payment_status]);
    }

    public function test_an_open_cancellation_request_is_not_overtaken(): void
    {
        $order = $this->overdue();
        $service = app(CancellationService::class);
        $request = $service->request($order, 'x', $this->admin(), true);
        $this->sweep();
        $this->assertSame(['pending', 9], [$order->fresh()->order_status, $this->stock($order)]);
        $service->approve($request, $this->admin());
        $this->travel(11)->minutes();
        $this->sweep();
        $this->assertSame(['cancelled', 10, false], [$order->fresh()->order_status, $this->stock($order), $order->fresh()->isExpired()]);
    }

    public function test_the_customer_sees_the_deadline_and_cannot_pay_after_it(): void
    {
        $order = $this->overdue(minutes: -20);
        $this->actingAs($order->user);
        $time = $order->payment_expires_at->inStoreTime()->format('g:i A');
        $this->get(route('orders.pay', $order))->assertOk()->assertSee($time)->assertSee('data-seconds', false)->assertSee('razorpay-pay-button', false);
        $this->get(route('orders.show', $order))->assertSee($time)->assertSee('Complete Payment');

        // Time is over and Razorpay is not sure: no button to pay a second time.
        $this->travel(21)->minutes();
        $this->attempts = [['status' => 'created']];
        $this->get(route('orders.pay', $order))->assertRedirect(route('orders.show', $order));
        $this->get(route('orders.show', $order))->assertSee('Please do not pay again')->assertDontSee('Complete Payment');

        $this->travel(1)->minutes();
        $this->attempts = [];
        $this->get(route('orders.pay', $order))->assertRedirect(route('orders.show', $order));
        $this->assertTrue($order->fresh()->isExpired());
        $this->get(route('orders.show', $order))->assertSee('was not paid in time')->assertSee('Not paid')->assertDontSee('Complete Payment');
        $this->get(route('orders.pay', $order))->assertRedirect(route('orders.show', $order));
        $this->expectException(\RuntimeException::class);
        app(RazorpayPaymentService::class)->ensureGatewayOrder($order->fresh());
    }

    public function test_ordering_again_uses_todays_stock_and_price(): void
    {
        $order = $this->overdue();
        $this->actingAs($order->user)->post(route('orders.again', $order))->assertNotFound();
        $this->sweep();
        $variant = ProductVariant::find($order->items->first()->product_variant_id);
        $variant->update(['single_price' => 650]);
        $this->actingAs($this->admin())->post(route('orders.again', $order))->assertNotFound();
        $this->actingAs($order->user);
        $this->post(route('orders.again', $order))->assertRedirect(route('shopping-cart'))->assertSessionHas('success');
        $this->post(route('orders.again', $order));
        $this->assertDatabaseHas('cart_items', ['product_variant_id' => $variant->id, 'quantity' => 1]);
        $this->get(route('shopping-cart'))->assertSee('650');
        DB::table('cart_items')->delete();
        $variant->update(['stock_quantity' => 0]);
        $this->post(route('orders.again', $order))->assertSessionHas('error');
        $this->assertSame('cancelled', $order->fresh()->order_status);
    }

    public function test_admin_page_check_and_release_by_hand(): void
    {
        $old = $this->overdue(['payment_expires_at' => null]);
        $unclear = $this->overdue();
        $this->attempts = [['status' => 'created']];
        $this->sweep();
        $this->actingAs($this->admin('Asha'));
        $this->get(route('admin.sales.unpaid.index'))->assertOk()->assertSee($old->order_number)->assertSee('No time limit')->assertSee('Check and release');
        $this->get(route('admin.sales.unpaid.index', ['show' => 'review']))->assertOk()->assertSee($unclear->order_number)->assertDontSee($old->order_number)->assertSee('Release by hand');
        $this->get(route('admin.sales.unpaid.index', ['show' => 'stock']))->assertOk()->assertSee($old->items->first()->variant_sku);
        $this->get(route('admin.dashboard'))->assertSee('online payment to check');

        $this->post(route('admin.sales.unpaid.check', $unclear))->assertSessionHas('warning');
        $this->post(route('admin.sales.unpaid.release', $unclear), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.sales.unpaid.release', $unclear), ['note' => 'Dashboard shows a dropped payment'])->assertSessionHas('success');
        $this->assertSame(['cancelled', 10], [$unclear->fresh()->order_status, $this->stock($unclear)]);
        $this->assertStringContainsString('Asha: Dashboard shows', $unclear->fresh()->cancellation_reason);

        $this->attempts = [];
        $this->post(route('admin.sales.unpaid.check', $old))->assertSessionHas('success');
        $this->assertSame(['cancelled', 10], [$old->fresh()->order_status, $this->stock($old)]);
        $this->get(route('admin.sales.unpaid.index', ['show' => 'expired']))->assertSee($old->order_number)->assertSee('Closed, items back in stock');
        $this->get(route('admin.sales.orders.show', $old))->assertOk()->assertSee('Not paid in time');
    }

    public function test_permissions_and_settings(): void
    {
        $order = $this->overdue();
        $this->post(route('admin.sales.unpaid.check', $order))->assertRedirect();
        $this->actingAs($order->user)->post(route('admin.sales.unpaid.release', $order), ['note' => 'let me in please']);
        $this->assertSame('pending', $order->fresh()->order_status);

        $this->actingAs($this->admin());
        $form = ['cancel_until' => 'confirmed', 'unpaid_release' => '1', 'current_password' => 'password'];
        $this->put(route('admin.settings.order-policies.update'), $form + ['unpaid_minutes' => 5])->assertSessionHasErrors('unpaid_minutes');
        $this->put(route('admin.settings.order-policies.update'), $form + ['unpaid_minutes' => 20])->assertSessionHasNoErrors();
        $this->assertSame(20, app(UnpaidOrders::class)->minutes());
        $this->get(route('admin.settings.order-policies.index'))->assertOk()->assertSee('value="20"', false);
    }

    public function test_it_runs_every_five_minutes(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'orders:expire-unpaid'));
        $this->assertSame(['*/5 * * * *', true], [$event?->expression, $event?->withoutOverlapping]);
    }

    public function test_example_emails_are_marked_in_subject_and_body(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.shop.example', 'mail.from.address' => 'care@shop.example']);
        $mail = (new TransactionalMail('Your order ORD-1024 is confirmed', 'Hello Asha'))->markAsTest();
        $mail->assertHasSubject('[TEST] Your order ORD-1024 is confirmed')->assertSeeInHtml('[TEST] This is an example')->assertSeeInText('[TEST] This is an example');
        $this->actingAs($this->admin())->post(route('admin.settings.email.notifications.test', 'order_shipped'));
        Mail::assertSent(TransactionalMail::class, fn ($sent) => str_starts_with($sent->title, '[TEST] ') && str_starts_with($sent->body, '[TEST] '));
    }
}
