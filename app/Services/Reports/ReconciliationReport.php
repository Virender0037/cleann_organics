<?php

namespace App\Services\Reports;

use App\Models\Order;
use App\Models\Refund;
use App\Services\Finance\OrderMoney;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** Finds orders whose order, payment and refund records do not agree, and money that needs a decision. Changes nothing. */
class ReconciliationReport extends Report
{
    public const CHECKS = [
        'no_payment' => ['Order says paid, payment does not', 'The order counts as revenue, but no received payment is recorded.'],
        'order_behind' => ['Payment received, order says unpaid', 'Money is recorded, but the order was never marked paid.'],
        'amount' => ['Payment and order total differ', 'The amount received is not the order total, and no items were cancelled.'],
        'gateway_amount' => ['Razorpay reported another amount', 'The payment was not accepted automatically. Check it in the Razorpay Dashboard.'],
        'over_refunded' => ['Refunded more than received', 'Processed refunds are higher than the payment.'],
        'status' => ['Refund status does not match', 'The payment status of the order does not match its processed refunds.'],
        'unknown' => ['Razorpay has not confirmed a refund', 'It was sent, but the answer never arrived. Open the refund and check it.'],
        'duplicate' => ['Second payment not paid back', 'The customer paid twice and the extra amount has not been returned.'],
        'cancelled' => ['Cancelled, money not returned', 'The order is cancelled and paid, and no refund is waiting.'],
        'cash' => ['Delivered, cash not recorded', 'Cash on Delivery order without a record of the cash.'],
    ];

    public string $title = 'Payment reconciliation';

    public string $subtitle = 'Orders whose payment, refund and order records do not agree';

    public string $empty = 'Everything agrees. No differences were found for these filters.';

    public ?string $searchFor = 'Order number';

    public string $note = 'This compares the shop\'s own records. It does not read your bank statement or the Razorpay settlement report; compare those with the money in and out report. Dates are the day the order was placed. Razorpay Test Mode is left out.';

    public function selects(): array
    {
        return ['check' => ['Difference', array_map(fn ($check) => $check[0], self::CHECKS)]];
    }

    public function query()
    {
        $orders = $this->between(Order::query()->genuine(), 'orders.created_at')->when($this->filter('search'), fn ($query, $search) => $query->where('order_number', 'like', $this->like($search)));
        $rows = fn () => OrderMoney::rows($orders);
        $paid = 'EXISTS (SELECT 1 FROM payments WHERE payments.order_id = order_money.id AND payments.status IN (\'paid\', \'refunded\'))';
        $received = "payment_status IN ('paid', 'partially_refunded', 'refunded')";
        $twice = "((SELECT COALESCE(SUM(d.amount_paise), 0) FROM duplicate_payments d WHERE d.order_id = order_money.id AND d.is_test = 0) - (SELECT COALESCE(SUM(r.amount_paise), 0) FROM refunds r WHERE r.order_id = order_money.id AND r.is_test = 0 AND r.is_duplicate_payment = 1 AND r.status = '".Refund::PROCESSED."'))";

        $legs = [
            'no_payment' => [$rows()->whereRaw("$received AND NOT $paid"), 'order_paise'],
            'order_behind' => [$rows()->whereRaw("NOT ($received) AND $paid"), 'order_paise'],
            'amount' => [$rows()->whereRaw("$received AND $paid AND collected_paise <> order_paise AND EXISTS (SELECT 1 FROM orders o WHERE o.id = order_money.id AND o.original_totals IS NULL)"), 'collected_paise - order_paise'],
            'gateway_amount' => [$rows()->whereRaw("EXISTS (SELECT 1 FROM payments WHERE payments.order_id = order_money.id AND payments.status <> 'paid' AND payments.failure_reason LIKE 'Amount mismatch%')"), 'order_paise'],
            'over_refunded' => [$rows()->whereRaw('refunded_paise > collected_paise'), 'refunded_paise - collected_paise'],
            'status' => [$rows()->whereRaw("((payment_status = 'paid' AND processed_paise > 0) OR (payment_status = 'partially_refunded' AND (processed_paise = 0 OR processed_paise >= collected_paise)) OR (payment_status = 'refunded' AND processed_paise > 0 AND processed_paise < collected_paise))"), 'processed_paise'],
            'unknown' => [$rows()->whereRaw("EXISTS (SELECT 1 FROM refunds r WHERE r.order_id = order_money.id AND r.status = '".Refund::PROCESSING."' AND r.outcome_unknown = 1)"), 'waiting_paise'],
            'duplicate' => [$rows()->whereRaw("$twice > 0"), $twice],
            'cancelled' => [$rows()->whereRaw("order_status = 'cancelled' AND net_paise > waiting_paise"), 'net_paise - waiting_paise'],
            'cash' => [$rows()->whereRaw("order_status = 'delivered' AND payment_method = 'cod' AND payment_status = 'pending'"), 'order_paise'],
        ];

        $all = null;

        foreach ($legs as $check => [$leg, $amount]) {
            if (! $this->filter('check') || $this->filter('check') === $check) {
                $leg->selectRaw("'$check' as code, id as order_id, $amount as paise, created_at as ordered_at");
                $all = $all ? $all->unionAll($leg) : $leg;
            }
        }

        return DB::query()->fromSub($all, 'differences')->join('orders', 'orders.id', '=', 'differences.order_id')
            ->select('differences.*', 'orders.order_number', 'orders.payment_status')->orderByDesc('differences.order_id')->orderBy('code');
    }

    public function rows(): iterable
    {
        return $this->query()->get();
    }

    public function columns(): array
    {
        return [
            'order_number' => ['Order', 'order', fn ($row) => (new Order)->forceFill(['id' => $row->order_id, 'order_number' => $row->order_number])],
            'ordered' => ['Ordered', 'date', fn ($row) => $row->ordered_at],
            'difference' => ['Difference', 'text', fn ($row) => self::CHECKS[$row->code][0]],
            'amount' => ['Amount', 'money', fn ($row) => $row->paise],
            'payment' => ['Order payment', 'status', fn ($row) => $row->payment_status],
            'what_to_do' => ['What it means', 'text', fn ($row) => self::CHECKS[$row->code][1]],
        ];
    }

    public function summary(): array
    {
        $rows = DB::query()->fromSub($this->query()->reorder(), 'found')->selectRaw('code, COUNT(*) as number, SUM(paise) as paise')->groupBy('code')->get();

        return $rows->isEmpty()
            ? [['Differences', '0', 'All records agree']]
            : $rows->map(fn ($row) => [self::CHECKS[$row->code][0], number_format((int) $row->number), Money::show((int) $row->paise)])->all();
    }
}
