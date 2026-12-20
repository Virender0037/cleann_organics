<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Admin\DashboardMetrics;
use App\Services\Admin\DashboardPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        // A bad date falls back to the default period with a message, instead of redirecting the dashboard to itself.
        $validator = Validator::make($request->query(), [
            'from' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from', 'before:2100-01-01'],
        ]);
        $periodError = $validator->fails() ? $validator->errors()->first() : null;

        $period = $periodError ? DashboardPeriod::fromRequest(new Request) : DashboardPeriod::fromRequest($request);

        if ($period->days() > DashboardPeriod::MAX_DAYS) {
            $periodError = 'Choose a range of two years or less.';
            $period = DashboardPeriod::fromRequest(new Request);
        }

        $metrics = new DashboardMetrics($period);
        $previous = $period->previous();

        return view('admin.dashboard', [
            'period' => $period,
            'periodError' => $periodError,
            'sales' => $metrics->sales(),
            'salesBefore' => $metrics->sales($previous),
            'customers' => $metrics->customers(),
            'customersBefore' => $metrics->customers($previous),
            'unitsSold' => $metrics->unitsSold(),
            'unitsBefore' => $metrics->unitsSold($previous),
            'returnsRequested' => $metrics->returnsRequested(),
            'testOrders' => $metrics->testOrders(),
            'timeline' => $metrics->timeline(),
            'paymentMethods' => $metrics->byPaymentMethod(),
            'orderStatuses' => $metrics->byOrderStatus(),
            'shipmentStatuses' => $metrics->byShipmentStatus(),
            'topProducts' => $metrics->topProducts(),
            'categories' => $metrics->byCategory(),
            'work' => $metrics->openWork(),
            'stockAlerts' => DashboardMetrics::outOfStock()->with('product:id,name')->whereHas('product')->orderBy('id')->limit(4)->get()
                ->concat(DashboardMetrics::lowStock()->with('product:id,name')->whereHas('product')->orderBy('stock_quantity')->limit(4)->get()),
            'recentOrders' => Order::with(['user', 'payment'])->latest()->limit(8)->get(),
        ]);
    }
}
