<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateOrderStatusRequest;
use App\Models\Order;
use App\Models\Setting;
use App\Services\CsvExporter;
use App\Services\Shipping\FulfilmentService;
use App\Services\Shipping\NimbusPostService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesOrderController extends Controller
{
    /**
     * The single filter definition behind the list AND the CSV export, so the two can never
     * disagree. There is deliberately NO default filter: every order (any status, any payment
     * method) is listed unless the admin narrows it. Filters are validated against the known
     * values so a bad/foreign value simply matches nothing instead of silently doing nothing.
     */
    private function filtered(Request $request): Builder
    {
        return Order::with(['user', 'payment'])
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim((string) $request->input('search'));
                $query->where(function ($query) use ($search) {
                    $query->where('order_number', 'like', "%{$search}%")
                        ->orWhereHas('user', function ($query) use ($search) {
                            $query->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%");
                        });
                });
            })
            ->when($request->filled('order_status'), fn ($query) => $query->where('order_status', (string) $request->input('order_status')))
            ->when($request->filled('payment_status'), fn ($query) => $query->where('payment_status', (string) $request->input('payment_status')))
            ->when($request->filled('payment_method'), fn ($query) => $query->where('payment_method', (string) $request->input('payment_method')))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('created_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('created_at', '<=', $request->date('to')));
    }

    public function index(Request $request): View
    {
        $orders = $this->filtered($request)
            ->withCount('items')
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.sales.orders.index', compact('orders'));
    }

    public function export(Request $request, CsvExporter $exporter): StreamedResponse
    {
        $orders = $this->filtered($request)
            ->latest()
            ->lazy(200);

        $headers = ['id', 'order_number', 'customer_name', 'customer_email', 'total', 'payment_status', 'payment_method', 'order_status', 'date'];

        $rows = $orders->map(fn (Order $order) => [
            $order->id,
            $order->order_number,
            $order->user->name ?? null,
            $order->user->email ?? null,
            $order->grand_total,
            $order->payment_status,
            $order->payment_method,
            $order->order_status,
            $order->created_at->format('d M Y'),
        ]);

        return $exporter->stream('sales-orders.csv', $headers, $rows);
    }

    public function show(Order $order): View
    {
        $order->load(['user', 'address', 'items', 'payment', 'returns']);

        $order->load(['earnedVoucher', 'shipments', 'activeShipment']);

        $fulfilment = app(FulfilmentService::class);
        $nimbus = app(NimbusPostService::class);

        return view('admin.sales.orders.show', [
            'order' => $order,
            'shipmentBlockers' => $fulfilment->blockers($order),
            'packageSuggestion' => $fulfilment->packageSuggestion($order),
            'nimbusConfigured' => $nimbus->isConfigured(),
            // Setting NAMES only (never values) so the admin knows what to fill in .env.
            'nimbusMissing' => $nimbus->isEnabled() ? $nimbus->missingConfiguration() : ['NIMBUSPOST_ENABLED=true'],
        ]);
    }

    /**
     * Printer-friendly order / invoice sheet (opened in a new tab from the Orders
     * list and the order page). Read-only; sits in the same admin-only route
     * group as every other Sales screen, so guests and customers never reach it.
     */
    public function print(Order $order): View
    {
        $order->load(['user', 'items', 'payment', 'coupon']);

        return view('admin.sales.orders.print', [
            'order' => $order,
            'company' => Setting::cached('general'),
        ]);
    }

    /**
     * Moves an order forward through fulfilment (confirmed → packed →
     * shipped → delivered). Saved through the model (not a bulk query) so
     * the Order::updated hook fires: reaching "delivered" is what issues
     * the earned ₹ voucher (idempotently) and unlocks product reviews.
     */
    public function updateStatus(UpdateOrderStatusRequest $request, Order $order): RedirectResponse
    {
        $sequence = ['pending', 'confirmed', 'packed', 'shipped', 'delivered'];
        $target = $request->validated('status');

        $currentIndex = array_search($order->order_status, $sequence, true);

        if ($currentIndex === false || array_search($target, $sequence, true) <= $currentIndex) {
            return back()->with('error', 'That order cannot be moved to "'.$target.'" from "'.$order->order_status.'".');
        }

        // Payment gate: a prepaid order (Razorpay / Manual UPI / Bank Transfer) cannot be confirmed, packed, shipped or
        // delivered until its payment is verified. COD is collected on delivery, so its flow is unchanged. Existing
        // orders are never rewritten — this only refuses new moves.
        if ($order->payment_method !== 'cod' && ($blocked = $order->fulfilmentBlockedReason())) {
            return back()->with('error', 'This order cannot be marked "'.$target.'" yet: '.$blocked);
        }

        $order->update([
            'order_status' => $target,
            $target.'_at' => $order->{$target.'_at'} ?? now(),
        ]);

        return back()->with('success', 'Order marked as '.$target.'.');
    }
}
