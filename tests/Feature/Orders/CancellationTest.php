<?php

namespace Tests\Feature\Orders;

use App\Models\OrderCancellation;
use App\Models\Refund;
use App\Models\Shipment;
use App\Models\StockMovement;
use App\Services\Orders\CancellationService;
use App\Services\Orders\NotAllowed;
use App\Services\Payment\RazorpayPaymentService;
use App\Services\Shipping\FulfilmentNotAllowed;
use App\Services\Shipping\FulfilmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** NimbusPost and Razorpay are always faked. */
class CancellationTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private CancellationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->service = app(CancellationService::class);
    }

    private function open($order, array $units = []): OrderCancellation
    {
        return $this->service->request($order, 'Changed my mind', $this->admin(), true, $units);
    }

    private function refused(callable $work, string $part = ''): void
    {
        try {
            $work();
            $this->fail('This should have been refused.');
        } catch (NotAllowed $e) {
            $this->assertStringContainsString($part, $e->getMessage());
        }
    }

    public function test_customers_cannot_cancel_until_the_shop_allows_it(): void
    {
        $order = $this->orderOf([[$this->variant(), 1]], ['order_status' => 'pending', 'paid' => false, 'payment_method' => 'cod']);
        $this->actingAs($order->user)->get(route('orders.show', $order))->assertOk()->assertDontSee('Ask to cancel');
        $this->actingAs($order->user)->post(route('orders.cancel', $order), ['reason' => 'x'])->assertSessionHas('error');
        $this->assertDatabaseCount('order_cancellations', 0);

        $this->policy(['customer_cancellation' => '1']);
        $this->actingAs($order->user)->get(route('orders.show', $order))->assertSee('Ask to cancel');
        $this->actingAs($order->user)->post(route('orders.cancel', $order), ['reason' => 'Wrong size'])->assertSessionHas('success');
        $this->assertSame('pending', $order->fresh()->order_status, 'A request alone changes nothing.');
        $this->actingAs($order->user)->get(route('orders.show', $order))->assertSee('Cancellation requested')->assertDontSee('Ask to cancel');
        $this->actingAs($order->user)->post(route('orders.cancel', $order), ['reason' => 'again'])->assertSessionHas('error');

        $other = $this->orderOf([[$this->variant(), 1]], ['order_status' => 'pending']);
        $this->actingAs($order->user)->post(route('orders.cancel', $other), ['reason' => 'x'])->assertNotFound();
    }

    public function test_the_shops_limits_for_customers(): void
    {
        $this->policy(['customer_cancellation' => '1', 'cancel_until' => 'confirmed', 'cancel_prepaid' => '0']);
        $cod = ['payment_method' => 'cod', 'paid' => false];
        $this->assertNotNull($this->service->customerBlockedReason($this->orderOf([[$this->variant(), 1]], ['order_status' => 'confirmed'] + $cod)));
        $this->assertNotNull($this->service->customerBlockedReason($this->orderOf([[$this->variant(), 1]], ['order_status' => 'pending'])));
        $this->policy(['cancel_until' => 'shipped']);
        $this->assertNull($this->service->customerBlockedReason($this->orderOf([[$this->variant(), 1]], ['order_status' => 'packed'] + $cod)));
        $this->assertNotNull($this->service->customerBlockedReason($this->orderOf([[$this->variant(), 1]], ['order_status' => 'shipped'] + $cod)));
    }

    public function test_approval_cancels_restocks_once_and_asks_for_a_refund(): void
    {
        [$a, $b] = [$this->variant(4, 200), $this->variant(1, 100)];
        $order = $this->orderOf([[$a, 2], [$b, 1]], [], 50, 60);
        $cancellation = $this->open($order);
        $this->assertSame(4, $a->fresh()->stock_quantity);

        $this->service->approve($cancellation, $this->admin());
        $this->assertSame('cancelled', $order->fresh()->order_status);
        $this->assertSame([6, 2], [$a->fresh()->stock_quantity, $b->fresh()->stock_quantity]);
        $this->assertSame([51000, 'pending_approval', 'cancellation'], [Refund::sole()->amount_paise, Refund::sole()->status, Refund::sole()->source]);
        $this->assertSame('paid', $order->fresh()->payment_status, 'No money has gone back yet.');

        $this->refused(fn () => $this->service->approve($cancellation, $this->admin()));
        $this->assertSame(6, $a->fresh()->stock_quantity);
        $this->assertSame(2, StockMovement::where('type', 'cancellation')->count());
    }

    public function test_an_unpaid_order_needs_no_refund_and_a_rejection_needs_a_reason(): void
    {
        $order = $this->orderOf([[$this->variant(), 1]], ['payment_method' => 'cod', 'paid' => false]);
        $this->service->approve($this->open($order), $this->admin());
        $this->assertDatabaseCount('refunds', 0);

        $order = $this->orderOf([[$this->variant(), 1]]);
        $cancellation = $this->open($order);
        $this->actingAs($this->admin())->post(route('admin.sales.cancellations.reject', $cancellation), [])->assertSessionHasErrors('note');
        $this->actingAs($this->admin())->post(route('admin.sales.cancellations.reject', $cancellation), ['note' => 'Already packed'])->assertSessionHas('success');
        $this->assertSame('confirmed', $order->fresh()->order_status);
        $this->actingAs($order->user)->get(route('orders.show', $order))->assertSee('Already packed');
        $this->assertNotNull($this->open($order)); // a new request is possible after a decision
    }

    public function test_shipped_and_delivered_orders_cannot_be_cancelled_by_anyone(): void
    {
        foreach (['shipped', 'delivered', 'cancelled'] as $status) {
            $this->refused(fn () => $this->open($this->orderOf([[$this->variant(), 1]], ['order_status' => $status])));
        }

        $order = $this->orderOf([[$this->variant(), 1]]);
        $cancellation = $this->open($order);
        $order->update(['order_status' => 'shipped']); // meanwhile
        $this->refused(fn () => $this->service->approve($cancellation, $this->admin()), 'already shipped');
    }

    // ------------------------------------------------------------------ Courier

    public function test_a_booked_shipment_is_cancelled_first(): void
    {
        $variant = $this->variant(3);
        $order = $this->orderOf([[$variant, 1]]);
        $shipment = $this->shipmentFor($order);
        Http::fake(['*/v2/shipments/cancel' => Http::response(['success' => true, 'data' => ['order_status' => 'created']])]);
        $done = $this->service->approve($this->open($order), $this->admin());
        $this->assertSame(['approved', 'confirmed'], [$done->status, $done->courier_state]);
        $this->assertSame(['cancelled', 'AWB'.$order->id], [$shipment->fresh()->status, $shipment->fresh()->awb_number]);
        $this->assertSame(4, $variant->fresh()->stock_quantity);
    }

    public function test_when_the_courier_refuses_nothing_changes_and_the_request_stays_open(): void
    {
        $variant = $this->variant(3);
        $order = $this->orderOf([[$variant, 1]]);
        $this->shipmentFor($order);
        Http::fake(['*' => Http::response(['success' => false, 'error' => ['code' => 'INVALID', 'detail' => 'Already picked up']], 422)]);
        $done = $this->service->approve($this->open($order), $this->admin());
        $this->assertSame(['requested', 'refused'], [$done->status, $done->courier_state]);
        $this->assertStringContainsString('Already picked up', $done->decision_note);
        $this->assertSame(['confirmed', 3], [$order->fresh()->order_status, $variant->fresh()->stock_quantity]);
        $this->assertDatabaseCount('refunds', 0);
    }

    public function test_a_lost_answer_is_settled_later_from_what_nimbuspost_says(): void
    {
        $variant = $this->variant(3);
        $order = $this->orderOf([[$variant, 1]]);
        $shipment = $this->shipmentFor($order);
        $calls = 0;
        Http::fake([
            '*/v2/shipments/cancel' => function () use (&$calls) {
                $calls++;
                throw new ConnectionException('timeout');
            },
            '*/v2/tracking/*' => Http::response(['success' => true, 'data' => ['orderStatus' => 'created', 'shipment' => null, 'latest' => null]]),
        ]);
        $cancellation = $this->service->approve($this->open($order), $this->admin());
        $this->assertSame(['processing', 'unknown'], [$cancellation->status, $cancellation->courier_state]);
        $this->assertSame(['confirmed', 3], [$order->fresh()->order_status, $variant->fresh()->stock_quantity]);

        // Meanwhile nobody can ship, move on or cancel it a second time.
        $this->assertSame('This order is being cancelled.', $order->fresh()->fulfilmentBlockedReason());
        $this->actingAs($this->admin())->patch(route('admin.sales.orders.status.update', $order), ['status' => 'packed'])->assertSessionHas('error');
        $this->refused(fn () => $this->service->approve($cancellation, $this->admin()), 'in progress');
        $this->refused(fn () => $this->open($order), 'already open');

        $this->travel(3)->minutes();
        $this->artisan('orders:reconcile')->expectsOutputToContain('Settled 1');
        $this->assertSame(['cancelled', 4, 'cancelled'], [$order->fresh()->order_status, $variant->fresh()->stock_quantity, $shipment->fresh()->status]);
        $this->assertSame(1, $calls);
        $this->assertSame(1, Refund::count());
    }

    public function test_the_courier_agreed_but_our_own_save_failed(): void
    {
        $variant = $this->variant(3);
        $order = $this->orderOf([[$variant, 1]]);
        $shipment = $this->shipmentFor($order);
        Http::fake(['*/v2/shipments/cancel' => Http::response(['success' => true, 'data' => []]), '*/v2/tracking/*' => Http::response(['success' => true, 'data' => ['orderStatus' => 'created']])]);
        $broken = true;
        Shipment::updating(function () use (&$broken) {
            if ($broken) {
                throw new \PDOException('server has gone away');
            }
        });
        $cancellation = $this->service->approve($this->open($order), $this->admin());
        $this->assertSame('processing', $cancellation->status);
        $this->assertSame('booked', $shipment->fresh()->status);

        $broken = false;
        $this->assertSame('approved', $this->service->recover($cancellation)->status);
        $this->assertSame(['cancelled', 4], [$order->fresh()->order_status, $variant->fresh()->stock_quantity]);
    }

    public function test_a_shipment_being_booked_blocks_the_cancellation_and_the_other_way_round(): void
    {
        $order = $this->orderOf([[$this->variant(), 1]]);
        $this->shipmentFor($order, Shipment::CREATING);
        $this->refused(fn () => $this->service->approve($this->open($order), $this->admin()), 'being booked');

        $order = $this->orderOf([[$this->variant(), 1]]);
        OrderCancellation::create(['order_id' => $order->id, 'open_order_id' => $order->id, 'reason' => 'x', 'requested_by_type' => 'staff', 'status' => 'processing']);
        $this->expectException(FulfilmentNotAllowed::class);
        app(FulfilmentService::class)->createShipment($order, ['weight_grams' => 500, 'length_cm' => 10, 'width_cm' => 10, 'height_cm' => 10]);
    }

    public function test_money_that_arrives_after_the_cancellation_goes_into_a_refund_request(): void
    {
        $order = $this->razorpayOrder(500, 'live', ['paid' => false, 'order_status' => 'pending']);
        $order->payment->update(['gateway_payment_id' => null]);
        $this->service->approve($this->open($order), $this->admin());

        app(RazorpayPaymentService::class)->markCaptured($order, 'pay_LATE', $order->payment->gateway_order_id, null, 50000, 'INR');
        $this->assertSame(['cancelled', 'paid'], [$order->fresh()->order_status, $order->fresh()->payment_status]);
        $this->assertSame(['late_payment', 50000, 'pending_approval'], [Refund::sole()->source, Refund::sole()->amount_paise, Refund::sole()->status]);
        $this->actingAs($order->user)->get(route('orders.pay', $order))->assertRedirect(route('orders.show', $order));
    }

    // ------------------------------------------------------------------ Some items only

    public function test_partial_cancellation_is_off_by_default(): void
    {
        $order = $this->orderOf([[$this->variant(), 3]]);
        $this->refused(fn () => $this->open($order, [$order->items[0]->id => 1]), 'switched off');
    }

    public function test_cancelling_units_one_by_one_adds_up_to_the_paise(): void
    {
        $this->policy(['partial_cancellation' => '1']);
        [$a, $b] = [$this->variant(0, 33.33), $this->variant(0, 99.99)];
        $order = $this->orderOf([[$a, 3], [$b, 1]], [], 10.01, 60);
        $this->assertSame('249.97', $order->grand_total);
        [$first, $second] = [$order->items[0]->id, $order->items[1]->id];

        foreach ([1, 2, 3] as $done) {
            $this->service->approve($this->open($order->fresh(), [$first => 1]), $this->admin());
            $this->assertSame($done, $a->fresh()->stock_quantity);
        }

        $order = $order->fresh(['items']);
        $this->assertSame('confirmed', $order->order_status);
        $this->assertSame([0, 3], [$order->items[0]->quantity, $order->items[0]->cancelled_quantity]);
        $this->assertSame('249.97', (string) $order->original_totals['grand_total']);
        $refunded = (int) Refund::sum('amount_paise');
        $this->assertSame(24997, $refunded + (int) round($order->grand_total * 100), 'Refunds plus what is left are what was paid.');
        $this->assertSame((int) round($order->grand_total * 100), (int) round(($order->subtotal - $order->discount_amount + $order->shipping_amount) * 100));
        $this->assertSame('60.00', $order->shipping_amount);

        $this->refused(fn () => $this->open($order, [$first => 1]), 'still part of the order');
        // The last item is the whole rest of the order: that is a full cancellation.
        $last = $this->open($order, [$second => 1]);
        $this->assertSame('full', $last->scope);
        $this->service->approve($last, $this->admin());
        $this->assertSame(24997, (int) Refund::sum('amount_paise'));
        $this->assertSame('cancelled', $order->fresh()->order_status);
        $this->assertSame([3, 1], [$a->fresh()->stock_quantity, $b->fresh()->stock_quantity]);
    }

    public function test_a_cash_on_delivery_customer_owes_the_new_total(): void
    {
        $this->policy(['partial_cancellation' => '1']);
        $order = $this->orderOf([[$this->variant(0, 100), 3]], ['payment_method' => 'cod', 'paid' => false], 0, 60);
        $this->service->approve($this->open($order, [$order->items[0]->id => 1]), $this->admin());
        $this->assertSame(['260.00', '260.00'], [$order->fresh()->grand_total, $order->payment->fresh()->amount]);
        $this->assertDatabaseCount('refunds', 0);
    }

    public function test_partial_is_refused_while_an_online_payment_is_open_or_a_parcel_is_booked(): void
    {
        $this->policy(['partial_cancellation' => '1']);
        $unpaid = $this->orderOf([[$this->variant(), 3]], ['payment_method' => 'razorpay', 'paid' => false]);
        $this->refused(fn () => $this->open($unpaid, [$unpaid->items[0]->id => 1]), 'online payment');

        $booked = $this->orderOf([[$this->variant(), 3]]);
        $this->shipmentFor($booked);
        $this->refused(fn () => $this->service->approve($this->open($booked, [$booked->items[0]->id => 1]), $this->admin()), 'whole parcel');
        $foreign = $this->orderOf([[$this->variant(), 3]]);
        $this->refused(fn () => $this->open($foreign, [$booked->items[0]->id => 1]));
    }

    public function test_the_admin_screens_show_the_request_and_its_history(): void
    {
        $order = $this->orderOf([[$this->variant(), 1]]);
        $admin = $this->admin('Ravi');
        $this->actingAs($admin)->post(route('admin.sales.cancellations.store', $order), ['reason' => 'Customer phoned'])->assertSessionHas('success');
        $cancellation = OrderCancellation::sole();
        $this->actingAs($admin)->get(route('admin.sales.cancellations.show', $cancellation))->assertOk()->assertSee('Customer phoned')->assertSee('Approve and cancel');
        $this->actingAs($admin)->post(route('admin.sales.cancellations.approve', $cancellation))->assertSessionHas('success');
        $this->actingAs($admin)->get(route('admin.sales.orders.show', $order))->assertOk()->assertSee('Cancellation approved')->assertSee('Refund requested')->assertSee('Ravi');
        $this->assertDatabaseHas('activity_logs', ['module' => 'cancellations', 'subject_id' => $cancellation->id, 'user_id' => $admin->id]);
    }
}
