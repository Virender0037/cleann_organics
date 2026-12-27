<?php

namespace Tests\Feature\Orders;

use App\Models\Refund;
use App\Models\RefundEvent;
use App\Services\Orders\NotAllowed;
use App\Services\Orders\RefundService;
use App\Services\Payment\RazorpayPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use LogicException;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** Razorpay is always faked: no refund is ever made. */
class RefundTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private RefundService $refunds;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->refunds = app(RefundService::class);
    }

    private function approved($payment, int $paise, string $key = 'k'): Refund
    {
        return $this->refunds->approve($this->refunds->request($payment, $paise, 'manual', 'Test', $key, $this->admin('A')), $this->admin('B'));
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

    private function webhook(string $event, array $entity)
    {
        $body = json_encode(['event' => $event, 'payload' => ['refund' => ['entity' => $entity]]]);

        return $this->call('POST', '/api/webhooks/razorpay', [], [], [], ['HTTP_X-Razorpay-Signature' => hash_hmac('sha256', $body, 'hook'), 'CONTENT_TYPE' => 'application/json'], $body);
    }

    public function test_refunds_together_never_exceed_the_payment(): void
    {
        $payment = $this->orderOf([[$this->variant(5, 500), 1]])->payment;
        $this->refunds->request($payment, 30000, 'manual', 'x', 'a');
        $this->assertSame(20000, $this->refunds->refundable($payment));
        $this->refused(fn () => $this->refunds->request($payment, 20001, 'manual', 'x', 'b'), '₹200.00');
        $this->refused(fn () => $this->refunds->request($payment, 0, 'manual', 'x', 'c'));
        $this->refused(fn () => $this->refunds->request($payment, -5, 'manual', 'x', 'd'));
        $this->refunds->request($payment, 20000, 'manual', 'x', 'e');
        $this->refused(fn () => $this->refunds->request($payment, 1, 'manual', 'x', 'f'), 'Nothing is left');
    }

    public function test_a_rejected_or_failed_refund_frees_its_amount_and_an_unpaid_order_has_none(): void
    {
        $payment = $this->orderOf([[$this->variant(5, 500), 1]])->payment;
        $refund = $this->refunds->request($payment, 50000, 'manual', 'x', 'a');
        $this->refunds->reject($refund, $this->admin(), 'no');
        $this->assertSame(50000, $this->refunds->refundable($payment));
        $this->assertSame(0, $this->refunds->refundable($this->orderOf([[$this->variant(), 1]], ['paid' => false])->payment));
    }

    public function test_the_same_request_twice_is_one_refund(): void
    {
        $payment = $this->orderOf([[$this->variant(5, 500), 1]])->payment;
        $this->assertTrue($this->refunds->request($payment, 40000, 'manual', 'x', 'same')->is($this->refunds->request($payment, 40000, 'manual', 'x', 'same')));
        $this->assertDatabaseCount('refunds', 1);
    }

    public function test_the_requester_cannot_approve_unless_the_shop_allows_it(): void
    {
        $payment = $this->orderOf([[$this->variant(5, 500), 1]])->payment;
        $asha = $this->admin('Asha');
        $refund = $this->refunds->request($payment, 100, 'manual', 'x', 'a', $asha);
        $this->refused(fn () => $this->refunds->approve($refund, $asha), 'Someone else');
        $this->policy(['refund_second_person' => '0']);
        $this->assertSame('approved', $this->refunds->approve($refund, $asha)->status);
    }

    public function test_a_manual_refund_counts_only_with_a_payout_reference(): void
    {
        $order = $this->orderOf([[$this->variant(5, 500), 1]], ['payment_method' => 'cod', 'order_status' => 'delivered']);
        $refund = $this->refunds->request($order->payment, 10000, 'manual', 'x', 'a');
        $this->refused(fn () => $this->refunds->recordPayout($refund, $this->admin(), 'upi', 'UTR1'), 'Approve');
        $this->refunds->approve($refund, $this->admin());
        $this->refused(fn () => $this->refunds->recordPayout($refund, $this->admin(), 'upi', ' '), 'reference');
        $this->assertSame('paid', $order->fresh()->payment_status);

        $done = $this->refunds->recordPayout($refund, $this->admin('Pay'), 'upi', 'UTR1');
        $this->assertSame(['processed', 'UTR1', 'Pay'], [$done->status, $done->payout_reference, $done->processed_by_name]);
        $this->assertSame('partially_refunded', $order->fresh()->payment_status);
        $this->refused(fn () => $this->refunds->recordPayout($refund, $this->admin(), 'upi', 'UTR2'));
        $this->assertSame('500.00', $order->payment->fresh()->amount);
        $this->assertSame('paid', $order->payment->fresh()->status);
    }

    public function test_nothing_is_sent_while_sending_is_switched_off(): void
    {
        $refund = $this->approved($this->razorpayOrder()->payment, 10000);
        $this->refused(fn () => $this->refunds->send($refund, $this->admin()), 'switched off');
        $this->assertSame('approved', $refund->fresh()->status);
    }

    public function test_a_full_refund_through_razorpay(): void
    {
        $this->policy(['razorpay_refunds' => '1']);
        $order = $this->razorpayOrder();
        $refund = $this->approved($order->payment, 50000);
        Http::fake(['*/refund' => Http::response(['id' => 'rfnd_1', 'amount' => 50000, 'payment_id' => $order->payment->gateway_payment_id, 'status' => 'processed'])]);

        $this->assertSame('processed', $this->refunds->send($refund, $this->admin())->status);
        Http::assertSent(fn ($request) => $request['amount'] === 50000 && $request['receipt'] === $refund->refund_number && $request->hasHeader('X-Refund-Idempotency', $refund->refund_number) && str_contains($request->url(), $order->payment->gateway_payment_id));
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->refused(fn () => $this->refunds->send($refund, $this->admin()));
        Http::assertSentCount(1);
    }

    public function test_a_clear_refusal_is_failed_and_frees_the_amount(): void
    {
        $this->policy(['razorpay_refunds' => '1']);
        $order = $this->razorpayOrder();
        $refund = $this->approved($order->payment, 50000);
        Http::fake(['*/refund' => Http::response(['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'Your account does not have enough balance']], 400)]);
        $failed = $this->refunds->send($refund, $this->admin());
        $this->assertSame('failed', $failed->status);
        $this->assertStringContainsString('enough balance', $failed->failure_reason);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(50000, $this->refunds->refundable($order->payment));
    }

    public function test_a_lost_answer_stays_open_holds_the_amount_and_is_never_sent_again(): void
    {
        $this->policy(['razorpay_refunds' => '1']);

        foreach ([fn () => throw new ConnectionException('timeout'), fn () => Http::response('Bad gateway', 502), fn () => Http::response([], 429), fn () => Http::response('<html>', 200)] as $i => $answer) {
            $order = $this->razorpayOrder();
            $refund = $this->approved($order->payment, 50000, 'k'.$i);
            Http::swap(new Factory);
            Http::fake(['*/refund' => $answer]);
            $sent = $this->refunds->send($refund, $this->admin());
            $this->assertSame(['processing', true], [$sent->status, $sent->outcome_unknown]);
            $this->assertSame(0, $this->refunds->refundable($order->payment));
            $this->assertSame('paid', $order->fresh()->payment_status);
            $this->refused(fn () => $this->refunds->send($refund, $this->admin()));
            $this->refused(fn () => $this->refunds->reject($refund, $this->admin(), 'x'));
        }
    }

    public function test_checking_finds_a_refund_whose_answer_was_lost(): void
    {
        $this->policy(['razorpay_refunds' => '1']);
        $order = $this->razorpayOrder();
        $refund = $this->approved($order->payment, 50000);
        Http::fake([
            '*/refund' => Http::response('', 504),
            '*/refunds*' => Http::response(['items' => [['id' => 'rfnd_other', 'amount' => 1, 'receipt' => 'X'], ['id' => 'rfnd_9', 'amount' => 50000, 'payment_id' => $order->payment->gateway_payment_id, 'receipt' => $refund->refund_number, 'status' => 'processed']]]),
        ]);
        $this->refunds->send($refund, $this->admin());
        $this->travel(6)->minutes();
        $this->artisan('orders:reconcile')->expectsOutputToContain('Settled 1')->assertSuccessful();
        $this->assertSame(['processed', 'rfnd_9', false], [$refund->fresh()->status, $refund->fresh()->gateway_refund_id, $refund->fresh()->outcome_unknown]);
        $this->assertSame('refunded', $order->fresh()->payment_status);
    }

    public function test_only_a_person_may_reopen_a_refund_razorpay_does_not_know_and_only_after_a_while(): void
    {
        $this->policy(['razorpay_refunds' => '1']);
        $refund = $this->approved($this->razorpayOrder()->payment, 50000);
        Http::fake(['*/refund' => Http::response('', 504), '*/refunds*' => Http::response(['items' => []])]);
        $this->refunds->send($refund, $this->admin());
        $this->refused(fn () => $this->refunds->check($refund->fresh(), $this->admin()), 'Do not send it again');
        $this->travel(16)->minutes();
        $this->artisan('orders:reconcile')->expectsOutputToContain('still waiting 1');
        $this->assertSame('processing', $refund->fresh()->status);
        $this->assertSame('approved', $this->refunds->check($refund->fresh(), $this->admin())->status);
    }

    public function test_when_razorpay_cannot_be_asked_nothing_changes(): void
    {
        $this->policy(['razorpay_refunds' => '1']);
        $refund = $this->approved($this->razorpayOrder()->payment, 50000);
        Http::fake(['*' => Http::response('', 500)]);
        $this->refunds->send($refund, $this->admin());
        $this->travel(1)->hours();
        $this->refused(fn () => $this->refunds->check($refund->fresh(), $this->admin()), 'stays as it is');
        $this->assertSame('processing', $refund->fresh()->status);
    }

    public function test_the_webhook_can_arrive_first_twice_and_late(): void
    {
        $this->policy(['razorpay_refunds' => '1']);
        $order = $this->razorpayOrder();
        $refund = $this->approved($order->payment, 20000);
        $entity = ['id' => 'rfnd_1', 'amount' => 20000, 'payment_id' => $order->payment->gateway_payment_id, 'receipt' => $refund->refund_number, 'status' => 'processed'];

        // Arrives while our own request is still waiting for its answer.
        Http::fake(['*/refund' => function () use ($entity) {
            $this->webhook('refund.processed', $entity)->assertOk();

            return Http::response(['status' => 'pending'] + $entity);
        }]);
        $this->assertSame('processed', $this->refunds->send($refund, $this->admin())->status);

        $this->webhook('refund.processed', $entity)->assertOk();
        $this->webhook('refund.failed', $entity)->assertOk();
        $this->assertSame('processed', $refund->fresh()->status);
        $this->assertSame(1, RefundEvent::where('refund_id', $refund->id)->where('event', 'processed')->count());
        $this->assertSame('partially_refunded', $order->fresh()->payment_status);
        $this->assertDatabaseCount('refunds', 1);
    }

    public function test_a_failed_webhook_and_a_wrong_amount(): void
    {
        $this->policy(['razorpay_refunds' => '1']);
        $order = $this->razorpayOrder();
        $refund = $this->approved($order->payment, 20000);
        $entity = ['id' => 'rfnd_1', 'amount' => 20000, 'payment_id' => $order->payment->gateway_payment_id, 'receipt' => $refund->refund_number, 'status' => 'pending'];
        Http::fake(['*/refund' => Http::response($entity)]);
        $this->assertSame(['processing', false], [($sent = $this->refunds->send($refund, $this->admin()))->status, $sent->outcome_unknown]);

        $this->webhook('refund.processed', ['amount' => 19999] + $entity);
        $this->assertSame('processing', $refund->fresh()->status);
        $this->webhook('refund.failed', $entity);
        $this->assertSame('failed', $refund->fresh()->status);
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_a_refund_made_in_the_razorpay_dashboard_is_recorded_once(): void
    {
        $order = $this->razorpayOrder();
        $entity = ['id' => 'rfnd_D', 'amount' => 15000, 'payment_id' => $order->payment->gateway_payment_id, 'status' => 'processed'];
        $this->webhook('refund.processed', $entity)->assertOk();
        $this->webhook('refund.processed', $entity)->assertOk();
        $refund = Refund::sole();
        $this->assertSame(['processed', 'razorpay_dashboard', 15000], [$refund->status, $refund->source, $refund->amount_paise]);
        $this->assertSame('partially_refunded', $order->fresh()->payment_status);
    }

    public function test_an_unsigned_or_wrong_mode_webhook_changes_nothing(): void
    {
        $order = $this->razorpayOrder(500, 'test');
        config(['services.razorpay.key' => 'rzp_live_KEY']); // the webhook secret now belongs to Live Mode
        $entity = ['id' => 'rfnd_D', 'amount' => 15000, 'payment_id' => $order->payment->gateway_payment_id, 'status' => 'processed'];
        $this->webhook('refund.processed', $entity)->assertOk();
        $this->postJson('/api/webhooks/razorpay', ['event' => 'refund.processed', 'payload' => ['refund' => ['entity' => $entity]]], ['X-Razorpay-Signature' => 'bad'])->assertStatus(400);
        $this->assertDatabaseCount('refunds', 0);
    }

    public function test_a_test_mode_refund_uses_test_keys_and_is_marked(): void
    {
        $this->policy(['razorpay_refunds' => '1']);
        $order = $this->razorpayOrder(500, 'test');
        $refund = $this->approved($order->payment, 50000);
        $this->assertTrue($refund->is_test);
        Http::fake(['*/refund' => Http::response(['id' => 'rfnd_t', 'amount' => 50000, 'payment_id' => $order->payment->gateway_payment_id, 'status' => 'processed'])]);
        $this->refunds->send($refund, $this->admin());
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Basic '.base64_encode('rzp_test_KEY:secret')));
        $this->assertSame(0, Refund::genuine()->count());
    }

    public function test_an_extra_payment_is_refunded_without_touching_the_order(): void
    {
        $order = $this->razorpayOrder();
        app(RazorpayPaymentService::class)->markCaptured($order, 'pay_EXTRA', $order->payment->gateway_order_id, null, 50000, 'INR');
        $payment = $order->payment->fresh();
        $this->assertSame(50000, $this->refunds->refundable($payment, 'pay_EXTRA'));
        $this->assertSame(0, $this->refunds->refundable($payment, 'pay_UNKNOWN'));

        $refund = $this->refunds->request($payment, 50000, 'duplicate_payment', 'Paid twice', 'd', null, ['gateway_payment_id' => 'pay_EXTRA']);
        $this->assertSame(['pay_EXTRA', true], [$refund->gateway_payment_id, $refund->is_duplicate_payment]);
        $this->refused(fn () => $this->refunds->request($payment, 1, 'duplicate_payment', 'x', 'e', null, ['gateway_payment_id' => 'pay_EXTRA']));
        $this->assertSame(50000, $this->refunds->refundable($payment), 'The original payment is still fully refundable.');
        $this->webhook('refund.processed', ['id' => 'rfnd_x', 'amount' => 50000, 'payment_id' => 'pay_EXTRA', 'receipt' => $refund->refund_number]);
        $this->assertSame('processed', $refund->fresh()->status);
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_history_cannot_be_rewritten(): void
    {
        $refund = $this->approved($this->orderOf([[$this->variant(5, 500), 1]])->payment, 100);
        $done = $this->refunds->recordPayout($refund, $this->admin(), 'cash', 'V-1');

        foreach ([fn () => $refund->update(['amount_paise' => 1]), fn () => $done->update(['status' => 'failed']), fn () => $done->delete(), fn () => $done->events->first()->update(['note' => 'x']), fn () => $done->events->first()->delete()] as $change) {
            try {
                $change();
                $this->fail('History was changed.');
            } catch (LogicException) {
                $this->assertSame(100, $done->fresh()->amount_paise);
            }
        }
    }

    // ------------------------------------------------------------------ Admin screens

    public function test_each_step_asks_for_its_own_password_and_a_double_click_is_one_request(): void
    {
        $order = $this->orderOf([[$this->variant(5, 500), 1]]);
        [$a, $b] = [$this->admin('A'), $this->admin('B')];
        $form = ['amount' => '99.50', 'reason' => 'Damaged cap', 'request_key' => 'f47ac10b-58cc-4372-a567-0e02b2c3d479'];
        $this->actingAs($a)->post(route('admin.sales.refunds.store', $order->payment), $form)->assertSessionHas('success');
        $this->actingAs($a)->post(route('admin.sales.refunds.store', $order->payment), $form);
        $refund = Refund::sole();
        $this->assertSame(9950, $refund->amount_paise);

        foreach (['abc', '-5', '1e3', '10.999'] as $bad) {
            $this->actingAs($a)->post(route('admin.sales.refunds.store', $order->payment), ['amount' => $bad] + $form)->assertSessionHasErrors('amount');
        }

        $this->actingAs($b)->post(route('admin.sales.refunds.approve', $refund), ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertSame('pending_approval', $refund->fresh()->status);
        $this->actingAs($b)->post(route('admin.sales.refunds.approve', $refund), ['current_password' => 'password'])->assertSessionHas('success');
        $this->actingAs($b)->post(route('admin.sales.refunds.payout', $refund), ['payout_method' => 'upi', 'payout_reference' => 'UTR99', 'current_password' => 'password'])->assertSessionHas('success');
        $this->actingAs($b)->get(route('admin.sales.refunds.show', $refund))->assertOk()->assertSee('UTR99')->assertSee('Damaged cap');
        $csv = $this->actingAs($b)->get(route('admin.sales.refunds.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('99.50', $csv);
    }
}
