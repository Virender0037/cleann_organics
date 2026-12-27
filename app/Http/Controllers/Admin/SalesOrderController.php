<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateOrderStatusRequest;
use App\Models\Order;
use App\Models\OrderCancellation;
use App\Models\Setting;
use App\Models\Shipment;
use App\Services\CsvExporter;
use App\Services\Orders\CancellationService;
use App\Services\Orders\OrderPolicies;
use App\Services\Shipping\FulfilmentService;
use App\Services\Shipping\NimbusPostService;
use App\Support\StoreTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        return Order::with(['user', 'payment', 'latestShipment'])
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim((string) $request->input('search'));
                $query->where(function ($query) use ($search) {
                    $query->where('order_number', 'like', "%{$search}%")
                        ->orWhereIn('id', Shipment::where('awb_number', 'like', "%{$search}%")->select('order_id'))
                        ->orWhereHas('user', function ($query) use ($search) {
                            $query->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%");
                        });
                });
            })
            ->when($request->filled('order_status'), fn ($query) => $query->where('order_status', (string) $request->input('order_status')))
            ->when($request->filled('payment_status'), fn ($query) => $query->where('payment_status', (string) $request->input('payment_status')))
            ->when($request->filled('payment_method'), fn ($query) => $query->where('payment_method', (string) $request->input('payment_method')))
            ->when($request->filled('shipping_status'), function ($query) use ($request) {
                $status = (string) $request->input('shipping_status');
                // "none" = nothing booked: no shipment at all, or only failed/cancelled attempts.
                $status === 'none'
                    ? $query->whereDoesntHave('shipments', fn ($shipment) => $shipment->whereNotIn('status', Shipment::RELEASED))
                    : $query->whereHas('latestShipment', fn ($shipment) => $shipment->where('status', $status));
            })
            ->when($this->day($request, 'from'), fn ($query, $day) => $query->where('created_at', '>=', StoreTime::startOf($day)))
            ->when($this->day($request, 'to'), fn ($query, $day) => $query->where('created_at', '<=', StoreTime::endOf($day)));
    }

    /** A valid Y-m-d filter value, or null: a malformed date filters nothing instead of causing an error. */
    private function day(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false ? $value : null;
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
            ->reorder()
            ->lazyByIdDesc(500);

        $headers = ['id', 'order_number', 'customer_name', 'customer_email', 'total', 'payment_status', 'payment_method', 'order_status', 'date', 'shipping_status', 'courier', 'awb_number'];

        $rows = $orders->map(fn (Order $order) => [
            $order->id,
            $order->order_number,
            $order->user->name ?? null,
            $order->user->email ?? null,
            $order->grand_total,
            $order->payment_status,
            $order->payment_method,
            $order->order_status,
            $order->created_at->inStoreTime()->format('d M Y'),
            $order->latestShipment ? $order->latestShipment->adminStatusLabel() : null,
            $order->latestShipment?->courier_name,
            $order->latestShipment?->awb_number,
        ]);

        return $exporter->stream('sales-orders.csv', $headers, $rows);
    }

    public function show(Order $order): View
    {
        $order->load(['user', 'address', 'items', 'payment', 'returns']);

        $order->load(['earnedVoucher', 'shipments', 'activeShipment', 'cancellations', 'refunds.events']);

        $fulfilment = app(FulfilmentService::class);
        $nimbus = app(NimbusPostService::class);

        return view('admin.sales.orders.show', [
            'order' => $order,
            'cancelBlocked' => app(CancellationService::class)->blockedReason($order),
            'partialCancellation' => app(OrderPolicies::class)->on('partial_cancellation'),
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

    /** For the person who packs: what goes into the parcel and where it goes. No prices, no payment details. */
    public function packingSlip(Order $order): View
    {
        $order->load(['items.variant:id,variant_name', 'activeShipment']);

        return view('admin.sales.orders.packing-slip', [
            'order' => $order,
            'items' => $order->items->where('quantity', '>', 0)->values(), // fully cancelled lines stay out of the box
            'company' => Setting::cached('general'),
            'warning' => $order->fulfilmentBlockedReason(),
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

        // Decided on the row as it is now: a cancellation or another admin may have been faster.
        $moved = DB::transaction(function () use ($order, $target) {
            $current = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($current->order_status !== $order->order_status || OrderCancellation::where('open_order_id', $order->id)->where('status', OrderCancellation::PROCESSING)->exists()) {
                return false;
            }

            return $current->update(['order_status' => $target, $target.'_at' => $current->{$target.'_at'} ?? now()]);
        });

        if (! $moved) {
            return back()->with('error', 'This order changed or is being cancelled. Reload the page and check it.');
        }

        return back()->with('success', 'Order marked as '.$target.'.');
    }

    /** A private note for staff. Never shown to the customer or sent to a courier. */
    public function updateNote(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate(['notes' => ['nullable', 'string', 'max:2000']]);

        $order->update(['notes' => $validated['notes'] ?? null]);

        return back()->with('success', 'Note saved.');
    }
}
