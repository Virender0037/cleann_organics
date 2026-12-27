<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesReportFilters;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\CsvExporter;
use App\Services\Finance\OrderMoney;
use App\Support\Money;
use App\Support\StoreTime;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesReportController extends Controller
{
    use HandlesReportFilters;

    private const PAYMENT_METHODS = ['cod', 'razorpay', 'manual_upi', 'bank_transfer', 'upi'];

    public function index(Request $request): View
    {
        $this->validatedFilters($request, [
            'payment_method' => ['nullable', 'in:'.implode(',', self::PAYMENT_METHODS)],
        ]);

        [$from, $to] = $this->dateRange($request, defaultToCurrentMonth: true);
        $method = $request->string('payment_method')->toString() ?: null;

        $totals = $this->money($from, $to, $method)->selectRaw("
            COALESCE(SUM(CASE WHEN order_status <> 'cancelled' THEN order_paise ELSE 0 END), 0) as placed,
            COALESCE(SUM(collected_paise), 0) as collected,
            COALESCE(SUM(refunded_paise), 0) as refunded,
            COALESCE(SUM(waiting_paise), 0) as waiting
        ")->first();
        $net = (int) $totals->collected - (int) $totals->refunded;

        // The breakdown and the daily table cover the same orders: paid, and not refunded in full.
        $parts = $this->paid($from, $to, $method)->selectRaw(self::PARTS)->first();
        $paidOrders = (int) $parts->orders;
        $daily = $this->daily($from, $to, $method)->orderByDesc('day')->paginate(31)->withQueryString();

        return view('admin.reports.sales.index', [
            'from' => $from,
            'to' => $to,
            'paymentMethods' => self::PAYMENT_METHODS,
            'metrics' => [
                'placed_order_value' => Money::float($totals->placed),
                'collected' => Money::float($totals->collected),
                'refunded_value' => Money::float($totals->refunded),
                'refunds_waiting' => Money::float($totals->waiting),
                'paid_revenue' => Money::float($net),
                'paid_orders' => $paidOrders,
                'average_order_value' => $paidOrders > 0 ? round($net / $paidOrders / 100, 2) : 0.0,
            ],
            'breakdown' => [
                'subtotal' => Money::float($parts->subtotal),
                'discount_amount' => Money::float($parts->discount),
                'shipping_amount' => Money::float($parts->shipping),
                'tax_amount' => Money::float($parts->tax),
                'grand_total' => Money::float($parts->order_total),
                'cancelled_items' => Money::float((int) $parts->collected - (int) $parts->order_total),
                'refunded' => Money::float($parts->refunded),
                'net' => Money::float($parts->net),
            ],
            'daily' => $daily,
        ]);
    }

    public function export(Request $request, CsvExporter $exporter): StreamedResponse
    {
        $this->validatedFilters($request, [
            'payment_method' => ['nullable', 'in:'.implode(',', self::PAYMENT_METHODS)],
        ]);

        [$from, $to] = $this->dateRange($request, defaultToCurrentMonth: true);
        $method = $request->string('payment_method')->toString() ?: null;

        $rupees = fn ($paise) => Money::rupees((int) $paise);
        $rows = $this->daily($from, $to, $method)->orderBy('day')->get()->map(fn ($r) => [
            $r->day, $r->orders, $rupees($r->subtotal), $rupees($r->discount), $rupees($r->shipping), $rupees($r->tax),
            $rupees($r->order_total), $rupees($r->collected), $rupees($r->refunded), $rupees($r->net),
        ]);

        return $exporter->stream(
            'sales-report.csv',
            ['date', 'paid_orders', 'subtotal', 'discount', 'shipping', 'tax', 'order_total', 'collected', 'refunded', 'paid_revenue'],
            $rows,
        );
    }

    /** Whole paise, whatever the column type. */
    private const PARTS = 'COUNT(*) as orders, COALESCE(SUM(subtotal_paise), 0) as subtotal, COALESCE(SUM(discount_paise), 0) as discount,
        COALESCE(SUM(shipping_paise), 0) as shipping, COALESCE(SUM(tax_paise), 0) as tax, COALESCE(SUM(order_paise), 0) as order_total,
        COALESCE(SUM(collected_paise), 0) as collected, COALESCE(SUM(refunded_paise), 0) as refunded, COALESCE(SUM(net_paise), 0) as net';

    /** Every genuine order placed in the range (never Razorpay Test Mode), with its money. */
    private function money(?Carbon $from, ?Carbon $to, ?string $method): Builder
    {
        return OrderMoney::rows($this->applyDateRange(Order::query()->genuine()->when($method, fn ($q) => $q->where('payment_method', $method)), $from, $to, 'orders.created_at'));
    }

    private function paid(?Carbon $from, ?Carbon $to, ?string $method): Builder
    {
        return $this->money($from, $to, $method)->whereIn('payment_status', Order::MONEY_RECEIVED);
    }

    private function daily(?Carbon $from, ?Carbon $to, ?string $method): Builder
    {
        $day = StoreTime::sql('created_at');

        return DB::query()->fromSub($this->paid($from, $to, $method)->selectRaw("$day as day, ".self::PARTS)->groupByRaw($day), 'days');
    }
}
