<?php

namespace Tests\Feature\Admin\Reports;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Services\Admin\DashboardMetrics;
use App\Services\Admin\DashboardPeriod;
use App\Services\Finance\Ledger;
use App\Services\Orders\RefundService;
use App\Services\Payment\ManualUpiPaymentService;
use App\Services\Payment\RazorpayPaymentService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** Revenue after refunds: every screen and file against figures worked out by hand or by separately written code. */
class FinancialAccuracyTest extends TestCase
{
    use MakesOrders;
    use RefreshDatabase;

    private User $staff;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.store_timezone' => 'Asia/Kolkata']);
        $this->staff = $this->admin();
        $this->manager = $this->admin('Manager');
    }

    private function paidOrder(string $method = 'bank_transfer', float $amount = 500, string $mode = 'live'): Order
    {
        return $method === 'razorpay' ? $this->razorpayOrder($amount, $mode) : $this->orderOf([[$this->variant(10, $amount), 1]], ['payment_method' => $method]);
    }

    /** A refund through the real service, stopped at the wanted state. Razorpay's answer is written as its webhook would. */
    private function refund(Order $order, float $rupees, string $state = 'processed', ?string $extraPayment = null): Refund
    {
        static $n = 0;
        $n++;
        $service = app(RefundService::class);
        $refund = $service->request($order->payment, Money::paise($rupees), $extraPayment ? 'duplicate_payment' : 'manual', 'Test', 'k'.$n, $this->staff, ['gateway_payment_id' => $extraPayment]);

        if ($state === 'pending') {
            return $refund;
        }

        $refund = $service->approve($refund, $this->manager);

        if ($refund->channel === 'manual') {
            return $state === 'approved' ? $refund : $service->recordPayout($refund, $this->staff, 'Bank transfer', 'OUT-'.$n);
        }

        $refund->forceFill(['status' => Refund::PROCESSING, 'gateway_refund_id' => 'rfnd_'.$n, 'sent_at' => now()])->save();
        $service->fromWebhook($state === 'failed' ? 'refund.failed' : 'refund.processed', ['id' => 'rfnd_'.$n, 'payment_id' => $refund->gateway_payment_id, 'amount' => $refund->amount_paise, 'currency' => 'INR', 'status' => $state, 'receipt' => $refund->refund_number], $refund->is_test ? 'test' : 'live');

        return $refund->fresh();
    }

    /** What every screen and file says is left, in rupees. */
    private function everywhere(): array
    {
        $this->actingAs($this->staff);
        $sales = $this->get('/admin/reports/sales')->assertOk()->viewData('metrics');
        $lines = fn (string $url, string $column) => $this->column($url, $column);
        $dashboard = (new DashboardMetrics(DashboardPeriod::fromRequest(new Request)));

        return [
            'dashboard' => Money::paise($dashboard->sales()['net_revenue']),
            'dashboard chart' => Money::paise(round(array_sum(array_column($dashboard->timeline(), 'revenue')), 2)),
            'sales report' => Money::paise($sales['paid_revenue']),
            'sales breakdown' => Money::paise($this->get('/admin/reports/sales')->viewData('breakdown')['net']),
            'sales csv' => $lines('/admin/reports/sales/export', 'paid_revenue'),
            'customers page' => Money::paise(round($this->get('/admin/customers')->viewData('customers')->sum('total_spent'), 2)),
            'customers csv' => $lines('/admin/reports/customers/export', 'total_spent'),
        ];
    }

    private function column(string $url, string $column): int
    {
        $rows = array_map(str_getcsv(...), array_filter(explode("\n", str_replace("\xEF\xBB\xBF", '', $this->get($url)->assertOk()->streamedContent()))));
        $at = array_search($column, array_shift($rows), true);
        $this->assertNotFalse($at, $column);

        return array_sum(array_map(fn ($row) => Money::paise($row[$at] === '' ? '0' : $row[$at]), $rows));
    }

    private function assertNet(int $rupees, ?int $netCollections = null): void
    {
        foreach ($this->everywhere() as $place => $paise) {
            $this->assertSame($rupees * 100, $paise, $place);
        }

        $this->assertSame(($netCollections ?? $rupees) * 100, Ledger::totals()['net'], 'ledger');
        $this->assertSame(($netCollections ?? $rupees) * 100, $this->column('/admin/reports/collections/export', 'net_collections'), 'collections csv');
    }

    public function test_a_payment_without_a_refund(): void
    {
        $this->paidOrder();
        $this->assertNet(500);
    }

    public function test_a_processed_part_refund_reduces_revenue_by_exactly_its_amount(): void
    {
        $order = $this->paidOrder('razorpay');
        $this->refund($order, 100);
        $this->assertSame('partially_refunded', $order->fresh()->payment_status);
        $this->assertNet(400);
    }

    public function test_a_full_refund_leaves_nothing(): void
    {
        $this->refund($this->paidOrder('razorpay'), 500);
        $this->assertNet(0);
        $this->assertSame(500_00, Ledger::totals()['gross']);
    }

    public function test_waiting_approved_and_failed_refunds_take_nothing_off(): void
    {
        $this->refund($this->paidOrder('razorpay'), 100, 'pending');
        $this->refund($this->paidOrder(), 100, 'approved');
        $this->refund($this->paidOrder('razorpay'), 100, 'failed');
        $this->assertNet(1500);

        $boxes = collect($this->get('/admin/reports/refunds')->viewData('report')->summary())->pluck(1, 0);
        $this->assertSame(['₹0.00', '₹200.00', '₹100.00'], [$boxes['Processed'], $boxes['Waiting'], $boxes['Failed']]);
        $this->assertSame(200.0, $this->get('/admin/reports/payments')->viewData('metrics')['refunds_waiting']);
    }

    public function test_several_part_refunds_add_up(): void
    {
        $order = $this->paidOrder('razorpay');
        array_map(fn ($amount) => $this->refund($order, $amount), [100, 49.99, 0.01]);
        $this->assertNet(350);
        $this->refund($order, 350);
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertNet(0);
    }

    public function test_a_second_payment_is_not_revenue_and_its_refund_does_not_reduce_revenue(): void
    {
        $order = $this->paidOrder('razorpay');
        app(RazorpayPaymentService::class)->markCaptured($order, 'pay_twice', null, null, 500_00, 'INR');
        app(RazorpayPaymentService::class)->markCaptured($order, 'pay_twice', null, null, 500_00, 'INR'); // the webhook again

        $this->assertDatabaseCount('duplicate_payments', 1);
        $this->assertNet(500, 1000); // the bank has 1,000; only 500 of it is revenue
        $this->get('/admin/reports/reconciliation')->assertSee('Second payment not paid back')->assertSee('₹500.00');

        $this->refund($order->fresh(), 500, 'processed', 'pay_twice');
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertNet(500);
        $this->assertSame(['collections' => 50000, 'duplicates' => 50000, 'gross' => 100000, 'refunds' => 0, 'duplicate_refunds' => 50000, 'net' => 50000], Ledger::totals());
        $this->get('/admin/reports/reconciliation')->assertDontSee('₹500.00');
    }

    public function test_test_mode_payments_and_refunds_count_nowhere(): void
    {
        $this->refund($this->paidOrder('razorpay', 500, 'test'), 200);
        $this->assertNet(0);
        $this->assertSame(0, array_sum(Ledger::totals()));
        $this->get('/admin/reports/refunds')->assertSee('Test')->assertViewHas('report', fn ($report) => $report->summary()[0][1] === '₹0.00');
    }

    public function test_cash_and_bank_refunds_count_only_after_the_payout_is_recorded(): void
    {
        foreach (['cod', 'bank_transfer'] as $method) {
            $order = $this->paidOrder($method);
            $refund = $this->refund($order, 100, 'approved');
            $before = Ledger::totals()['net'];
            app(RefundService::class)->recordPayout($refund, $this->staff, 'Bank transfer', 'UTR-'.$method);
            $this->assertSame($before - 100_00, Ledger::totals()['net']);
        }
        $this->assertNet(800);
        $this->assertSame(500_00, $this->column('/admin/reports/cod-collections/export', 'amount'));
        $this->assertSame(100_00, $this->column('/admin/reports/bank-transfers/export', 'refunded'));
    }

    public function test_money_is_on_the_day_it_moved_in_india(): void
    {
        Carbon::setTestNow('2026-03-10 10:00:00');
        $order = $this->paidOrder('cod');
        Carbon::setTestNow('2026-03-14 18:31:00'); // 15 March 00:01 in India
        Payment::whereKey($order->payment->id)->update(['paid_at' => now()]);
        Carbon::setTestNow('2026-03-20 18:29:00'); // 20 March 23:59 in India
        $this->refund($order->fresh(), 100);

        $rows = collect($this->actingAs($this->staff)->get('/admin/reports/collections?from=2026-03-01&to=2026-03-31')->assertOk()->viewData('rows')->items())->keyBy('day');
        $this->assertSame(['2026-03-20', '2026-03-15'], $rows->keys()->all());
        $this->assertSame([500_00, 0, -100_00], [(int) $rows['2026-03-15']->net, (int) $rows['2026-03-15']->refunds, (int) $rows['2026-03-20']->net]);
        // The sales report counts the same money on the day of the order.
        $this->assertSame('2026-03-10', $this->get('/admin/reports/sales?from=2026-03-01&to=2026-03-31')->viewData('daily')->first()->day);
        $this->assertSame(0, Ledger::totals(Carbon::parse('2026-03-20 18:29:01'))['net']);
    }

    public function test_an_order_marked_refunded_before_refund_records_existed_counts_as_fully_refunded(): void
    {
        $order = $this->paidOrder();
        $order->forceFill(['payment_status' => 'refunded'])->save();
        $order->payment->update(['refunded_at' => now()]);
        $this->assertNet(0);
        $this->assertSame([500_00, 500_00], [Ledger::totals()['gross'], Ledger::totals()['refunds']]);
    }

    public function test_product_and_category_reports_take_refunds_off_the_right_products(): void
    {
        [$soap, $oil] = [$this->variant(10, 100), $this->variant(10, 300)];
        $order = $this->orderOf([[$soap, 3], [$oil, 1]]); // 300 + 300
        $this->refund($order, 200); // names no item: 100 from each

        $rows = collect($this->actingAs($this->staff)->get('/admin/reports/products')->viewData('rows')->items());
        $this->assertSame([200.0, 200.0], $rows->pluck('revenue')->all());
        $this->assertSame([300.0, 300.0], $rows->pluck('gross')->all());
        $category = $this->get('/admin/reports/categories')->viewData('rows')->first();
        $this->assertSame([600.0, 200.0, 400.0], [$category->gross, $category->refunded, $category->revenue]);
        $this->assertSame(400_00, $this->column('/admin/reports/products/export', 'revenue'));
        $this->assertSame(400_00, $this->column('/admin/reports/categories/export', 'revenue'));
    }

    /** 160 orders with random payments and refunds, against totals added up line by line without any of the shop's queries. */
    public function test_a_mixed_history_matches_an_independent_calculation(): void
    {
        mt_srand(20261226);
        $start = Carbon::parse('2026-05-01 00:00:00');
        $byMonth = $orderNet = [];
        $soap = $this->variant(100000, 1);

        for ($i = 0; $i < 160; $i++) {
            $placed = $start->copy()->addMinutes(mt_rand(0, 60 * 24 * 60));
            $paid = $placed->copy()->addMinutes(mt_rand(0, 60 * 24 * 10));
            $paise = mt_rand(1, 200000);
            $method = ['razorpay', 'cod', 'bank_transfer', 'manual_upi'][mt_rand(0, 3)];
            $test = $method === 'razorpay' && mt_rand(1, 5) === 1;
            $isPaid = mt_rand(1, 4) > 1;
            $order = Order::forceCreate(['user_id' => $this->staff->id, 'order_number' => 'M-'.$i, 'subtotal' => Money::rupees($paise), 'grand_total' => Money::rupees($paise), 'payment_method' => $method, 'payment_status' => $isPaid ? 'paid' : ['pending', 'failed'][mt_rand(0, 1)], 'order_status' => mt_rand(1, 6) === 1 ? 'cancelled' : 'delivered', 'created_at' => $placed, 'updated_at' => $placed]);
            $payment = Payment::forceCreate(['order_id' => $order->id, 'payment_method' => $method, 'amount' => Money::rupees($paise), 'status' => $isPaid ? 'paid' : 'pending', 'paid_at' => $isPaid ? $paid : null, 'gateway_mode' => $method === 'razorpay' ? ($test ? 'test' : 'live') : null, 'gateway_order_id' => $method === 'razorpay' ? 'o'.$i : null, 'created_at' => $placed]);

            if (! $isPaid) {
                continue;
            }

            $month = fn (Carbon $at) => $at->copy()->setTimezone('Asia/Kolkata')->format('Y-m');
            $left = $paise;

            if (! $test) {
                $byMonth[$month($paid)] = ($byMonth[$month($paid)] ?? 0) + $paise;
            }

            foreach (range(1, mt_rand(1, 3)) as $r) {
                $amount = min($left, mt_rand(1, $paise));
                $status = ['processed', 'processed', 'failed', 'pending_approval', 'processing'][mt_rand(0, 4)];

                if ($amount < 1 || mt_rand(0, 1)) {
                    continue;
                }

                $back = $paid->copy()->addMinutes(mt_rand(1, 60 * 24 * 20));
                Refund::forceCreate(['refund_number' => "R-$i-$r", 'request_key' => "r-$i-$r", 'order_id' => $order->id, 'payment_id' => $payment->id, 'source' => 'manual', 'channel' => 'manual', 'is_test' => $test, 'amount_paise' => $amount, 'status' => $status, 'reason' => 'x', 'processed_at' => $status === 'processed' ? $back : null]);

                if ($status === 'processed') {
                    $left -= $amount;
                    $byMonth[$month($back)] = ($byMonth[$month($back)] ?? 0) - ($test ? 0 : $amount);
                }
            }

            DB::table('orders')->where('id', $order->id)->update(['payment_status' => $left === $paise ? 'paid' : ($left === 0 ? 'refunded' : 'partially_refunded')]);
            $orderNet[$month($placed)] = ($orderNet[$month($placed)] ?? 0) + ($test ? 0 : $left);
        }

        $this->actingAs($this->staff);

        foreach (['2026-05' => '31', '2026-06' => '30', '2026-07' => '31'] as $month => $last) {
            $range = "from=$month-01&to=$month-$last";
            $this->assertSame($byMonth[$month] ?? 0, $this->column('/admin/reports/collections/export?'.$range, 'net_collections'), "money moved in $month");
            $this->assertSame($orderNet[$month] ?? 0, $this->column('/admin/reports/sales/export?'.$range, 'paid_revenue'), "orders of $month");
            $this->assertSame(Money::float($orderNet[$month] ?? 0), $this->get('/admin/reports/sales?'.$range)->viewData('metrics')['paid_revenue']);
            $this->assertSame(Money::float($orderNet[$month] ?? 0), $this->dashboardFor("$month-01", "$month-$last"));
        }
    }

    private function dashboardFor(string $from, string $to): float
    {
        return (new DashboardMetrics(DashboardPeriod::fromRequest(new Request(['period' => 'custom', 'from' => $from, 'to' => $to]))))->sales()['net_revenue'];
    }

    // ---- Reconciliation and bank references ------------------------------

    public function test_reconciliation_names_each_difference_once_and_is_quiet_when_all_agrees(): void
    {
        $this->actingAs($this->staff);
        $this->paidOrder();
        $this->refund($this->paidOrder(), 100);
        $codes = fn () => collect($this->get('/admin/reports/reconciliation')->assertOk()->viewData('rows')->items())->pluck('code')->sort()->values()->all();
        $this->assertSame([], $codes());

        $this->paidOrder()->payment->update(['status' => 'pending']);
        $this->paidOrder()->forceFill(['payment_status' => 'pending'])->save();
        $this->paidOrder()->payment->update(['amount' => 499]);
        $this->paidOrder()->forceFill(['payment_status' => 'partially_refunded'])->save();
        $this->paidOrder()->forceFill(['order_status' => 'cancelled'])->save();
        $this->orderOf([[$this->variant(), 1]], ['payment_method' => 'cod', 'paid' => false, 'order_status' => 'delivered']);

        $this->assertSame(['amount', 'cancelled', 'cash', 'no_payment', 'order_behind', 'status'], $codes());
        $this->get('/admin/reports/reconciliation?check=cash')->assertSee('₹100.00')->assertDontSee('₹500.00');
        $this->assertCount(7, array_filter(explode("\n", $this->get('/admin/reports/reconciliation/export')->streamedContent())));
    }

    public function test_one_bank_reference_is_credited_once_unless_staff_explain_it(): void
    {
        $this->actingAs($this->staff);
        [$first, $second] = [$this->orderOf([[$this->variant(), 1]], ['paid' => false]), $this->orderOf([[$this->variant(), 1]], ['paid' => false])];
        $verify = fn (Order $order, array $data) => $this->patch(route('admin.sales.payments.verify', $order->payment), $data);

        $verify($first, [])->assertSessionHasErrors('reference');
        $verify($first, ['reference' => 'utr: hdfc-0012 34'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $first->fresh()->payment_status);

        $verify($second, ['reference' => 'UTRHDFC001234'])->assertSessionHasErrors('reference');
        $this->assertSame('pending', $second->fresh()->payment_status);
        $this->get(route('admin.sales.payments.show', $second->payment))->assertSee($first->order_number)->assertSee('separate_transfer');

        $verify($second, ['reference' => 'UTRHDFC001234', 'separate_transfer' => 1])->assertSessionHasErrors('admin_note');
        $verify($second, ['reference' => 'UTRHDFC001234', 'separate_transfer' => 1, 'admin_note' => 'Two transfers, same sender text'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $second->fresh()->payment_status);
        $this->assertSame($first->order_number, $second->payment->audits()->first()->details['same_reference_as_order']);

        // Another payment method has its own references.
        $upi = $this->orderOf([[$this->variant(), 1]], ['payment_method' => 'manual_upi', 'paid' => false]);
        $this->assertNull(app(ManualUpiPaymentService::class)->creditedElsewhere($upi->payment, 'UTRHDFC001234'));
    }

    public function test_an_export_contains_every_row_once_when_many_have_the_same_time(): void
    {
        $at = now()->startOfMonth()->addHour();
        $user = User::factory()->create();
        DB::table('orders')->insert(array_map(fn ($i) => ['id' => 5000 + $i, 'user_id' => $user->id, 'order_number' => 'E-'.$i, 'subtotal' => 1, 'grand_total' => 1, 'payment_method' => 'cod', 'payment_status' => 'paid', 'order_status' => 'delivered', 'created_at' => $at, 'updated_at' => $at], range(1, 1150)));
        DB::table('payments')->insert(array_map(fn ($i) => ['order_id' => 5000 + $i, 'payment_method' => 'cod', 'amount' => 1, 'status' => 'paid', 'paid_at' => $at, 'created_at' => $at, 'updated_at' => $at], range(1, 1150)));
        $this->actingAs($this->staff);

        foreach (['/admin/reports/payments/export', '/admin/reports/cod-collections/export', '/admin/reports/orders/export', '/admin/sales/orders/export', '/admin/sales/payments/export'] as $url) {
            $lines = array_slice(array_filter(explode("\n", $this->get($url)->assertOk()->streamedContent())), 1);
            $numbers = array_map(fn ($line) => preg_match('/E-\d+/', $line, $m) ? $m[0] : $line, $lines);
            $this->assertCount(1150, array_unique($numbers), $url);
            $this->assertCount(1150, $lines, $url);
        }
    }
}
