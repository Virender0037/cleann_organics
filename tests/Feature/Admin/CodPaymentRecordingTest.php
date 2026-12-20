<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAudit;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Payment\ManualUpiPaymentService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/** Recording Cash on Delivery money: who may, when, how much, and what is kept as proof. */
class CodPaymentRecordingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Asha Admin', 'role' => 'superadmin']);
    }

    private function order(array $order = [], array $payment = []): Order
    {
        $created = Order::create($order + [
            'user_id' => User::factory()->create(['role' => 'customer'])->id, 'order_number' => 'C-'.uniqid(),
            'subtotal' => 440, 'discount_amount' => 0, 'shipping_amount' => 60, 'tax_amount' => 0, 'grand_total' => 500,
            'payment_method' => 'cod', 'payment_status' => 'pending', 'order_status' => 'delivered', 'delivered_at' => now(),
        ]);
        Payment::create($payment + ['order_id' => $created->id, 'payment_method' => $created->payment_method, 'amount' => 500, 'status' => 'pending']);

        return $created->load('payment');
    }

    private function collect(Order $order, array $data = ['amount_received' => '500'], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->patch("/admin/sales/payments/{$order->payment->id}/collect", $data);
    }

    private function assertNothingRecorded(Order $order): void
    {
        $this->assertSame($order->payment_status, $order->fresh()->payment_status);
        $this->assertSame($order->payment->status, $order->payment->fresh()->status);
        $this->assertNull($order->payment->fresh()->paid_at);
        $this->assertSame(0, PaymentAudit::count());
    }

    public function test_the_record_names_the_admin_the_time_and_the_amount(): void
    {
        $this->travelTo('2026-12-20 10:00:00');
        $order = $this->order();

        $this->collect($order, ['amount_received' => '500.00', 'admin_note' => 'Courier remittance 12'])->assertSessionHas('success');

        $audit = PaymentAudit::sole();
        $this->assertSame([$order->payment->id, $this->admin->id, 'Asha Admin', 'cash_received', '500.00', 'Courier remittance 12', '2026-12-20 10:00:00'],
            [$audit->payment_id, $audit->user_id, $audit->admin_name, $audit->action, $audit->amount, $audit->note, (string) $audit->created_at]);
        $this->assertSame('500.00', $audit->details['order_total']);
        $this->actingAs($this->admin)->get("/admin/sales/payments/{$order->payment->id}")
            ->assertOk()->assertSee('Payment record')->assertSee('Asha Admin')->assertSee('Courier remittance 12');
    }

    public function test_guests_and_customers_cannot_record_cash(): void
    {
        $order = $this->order();

        $this->patch("/admin/sales/payments/{$order->payment->id}/collect", ['amount_received' => '500'])->assertRedirect('/admin/login');
        $this->collect($order, as: $order->user)->assertRedirect('/admin/login');
        $this->assertNothingRecorded($order);
    }

    public function test_only_a_delivered_order_can_be_recorded(): void
    {
        foreach (['pending', 'confirmed', 'packed', 'shipped', 'cancelled'] as $status) {
            $order = $this->order(['order_status' => $status, 'delivered_at' => null]);
            $this->collect($order)->assertSessionHas('error');
            $this->assertNothingRecorded($order);
        }
    }

    public function test_a_parcel_the_courier_is_returning_is_not_a_delivered_order(): void
    {
        foreach ([Shipment::RTO, Shipment::RTO_IN_TRANSIT, Shipment::RTO_DELIVERED] as $status) {
            $order = $this->order();
            Shipment::create(['order_id' => $order->id, 'active_order_id' => $order->id, 'status' => $status, 'payment_type' => 'cod', 'cod_amount' => 500, 'package_weight_grams' => 500]);
            $this->collect($order)->assertSessionHas('error');
            $this->assertNothingRecorded($order);
        }
    }

    public function test_the_amount_must_be_exactly_the_outstanding_balance(): void
    {
        $order = $this->order();

        foreach (['499.99', '500.01', '50', '5000'] as $wrong) {
            $this->collect($order, ['amount_received' => $wrong])->assertSessionHas('error');
        }
        foreach ([[], ['amount_received' => '0'], ['amount_received' => '-500'], ['amount_received' => 'abc'], ['amount_received' => ['500']], ['amount_received' => '500.001']] as $invalid) {
            $this->collect($order, $invalid)->assertSessionHasErrors('amount_received');
        }
        $this->assertNothingRecorded($order);

        // The payment row itself disagrees with the order: nobody can record it until that is sorted out.
        $broken = $this->order(payment: ['amount' => 450]);
        $this->collect($broken, ['amount_received' => '450'])->assertSessionHas('error');
        $this->collect($broken, ['amount_received' => '500'])->assertSessionHas('error');
        $this->assertNothingRecorded($broken);
    }

    public function test_other_payment_methods_can_never_be_recorded_as_cash(): void
    {
        foreach (['razorpay', 'bank_transfer', 'manual_upi', 'upi'] as $method) {
            $order = $this->order(['payment_method' => $method]);
            $this->collect($order)->assertSessionHas('error');
            $this->assertNothingRecorded($order);
        }

        // A mismatch between the order and its payment row is refused too.
        $mixed = $this->order(['payment_method' => 'razorpay'], ['payment_method' => 'cod']);
        $this->collect($mixed)->assertSessionHas('error');
        $this->assertNothingRecorded($mixed);
    }

    public function test_cash_is_recorded_only_once_even_from_a_stale_page(): void
    {
        $order = $this->order();
        $stale = Payment::find($order->payment->id); // loaded while still pending, like a second open tab
        $service = app(ManualUpiPaymentService::class);

        $this->assertNull($service->recordCashReceived($order->payment, '500', null, $this->admin));
        $paidAt = $order->payment->fresh()->paid_at;
        $this->travel(5)->minutes();
        $this->assertSame('The cash for this order has already been recorded.', $service->recordCashReceived($stale, '500', 'again', $this->admin));

        $this->assertEquals($paidAt, $order->payment->fresh()->paid_at);
        $this->assertSame(1, PaymentAudit::count());
        $this->assertEquals(500, Order::revenue()->sum('grand_total'));

        // Even if every check in the code were bypassed, the database refuses a second cash record.
        $this->expectException(UniqueConstraintViolationException::class);
        PaymentAudit::record($order->payment, PaymentAudit::CASH_RECEIVED, $this->admin, once: true);
    }

    public function test_failed_and_refunded_payments_are_left_alone(): void
    {
        foreach (['failed', 'refunded'] as $status) {
            $order = $this->order(['payment_status' => $status], ['status' => $status]);
            $this->collect($order)->assertSessionHas('error');
            $this->assertNothingRecorded($order);
        }
    }

    public function test_reports_follow_recorded_money_and_never_count_test_payments(): void
    {
        $cod = $this->order();
        $test = $this->order(['payment_method' => 'razorpay', 'payment_status' => 'paid', 'grand_total' => 9000], ['status' => 'paid', 'amount' => 9000, 'gateway_mode' => 'test', 'gateway_order_id' => 'order_t']);

        $sales = fn () => $this->actingAs($this->admin)->get('/admin/dashboard')->assertOk()->viewData('sales');
        $this->assertSame([0.0, 500.0, 0.0], [$sales()['net_revenue'], $sales()['cod_due'], $sales()['cod_collected']]);

        $this->collect($cod);
        $this->assertSame([500.0, 0.0, 500.0], [$sales()['net_revenue'], $sales()['cod_due'], $sales()['cod_collected']]);
        $this->get('/admin/reports/sales')->assertViewHas('metrics', fn ($metrics) => $metrics['paid_revenue'] === 500.0);
        $this->get('/admin/reports/payments')->assertViewHas('metrics', fn ($metrics) => $metrics['collected'] === 500.0);
        $this->assertTrue($test->isRazorpayTestPayment());
    }

    public function test_the_payment_history_cannot_be_rewritten(): void
    {
        $order = $this->order();
        $this->collect($order);
        $audit = PaymentAudit::sole();

        foreach ([fn () => $audit->update(['amount' => 1]), fn () => $audit->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('The audit record was changed.');
            } catch (LogicException) {
                $this->assertSame('500.00', PaymentAudit::sole()->amount);
            }
        }

        $this->admin->delete(); // the name stays on the record
        $this->assertSame([null, 'Asha Admin'], [$audit->fresh()->user_id, $audit->fresh()->admin_name]);
    }

    public function test_bank_transfer_decisions_are_recorded_as_well(): void
    {
        $order = $this->order(['payment_method' => 'bank_transfer', 'order_status' => 'pending']);
        $url = "/admin/sales/payments/{$order->payment->id}";

        $this->actingAs($this->admin)->patch("$url/reject", ['admin_note' => 'No transfer found']);
        $this->actingAs($this->admin)->patch("$url/verify", ['admin_note' => 'NEFT 991']);
        $this->actingAs($this->admin)->patch("$url/verify", ['admin_note' => 'pressed twice']);

        $this->assertSame([['rejected', 'Asha Admin'], ['verified', 'Asha Admin']], PaymentAudit::oldest('id')->get()->map(fn ($audit) => [$audit->action, $audit->admin_name])->all());
    }
}
