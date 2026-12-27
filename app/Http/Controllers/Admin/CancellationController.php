<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderCancellation;
use App\Services\Orders\CancellationService;
use App\Services\Orders\NotAllowed;
use App\Support\AdminAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CancellationController extends Controller
{
    public function __construct(private CancellationService $cancellations) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['status' => ['nullable', 'in:requested,processing,approved,rejected'], 'search' => ['nullable', 'string', 'max:100']]);

        return view('admin.sales.cancellations.index', [
            'cancellations' => OrderCancellation::with('order.user')
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->when($filters['search'] ?? null, fn ($query, $search) => $query->whereHas('order', fn ($order) => $order->where('order_number', 'like', '%'.addcslashes(trim($search), '%_\\').'%')))
                ->orderByRaw("CASE WHEN status IN ('requested', 'processing') THEN 0 ELSE 1 END")->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function show(OrderCancellation $cancellation): View
    {
        return view('admin.sales.cancellations.show', ['cancellation' => $cancellation->load(['order.user', 'order.items', 'order.payment', 'items.orderItem', 'shipment', 'refunds'])]);
    }

    public function store(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'units' => ['nullable', 'array', 'max:200'], 'units.*' => ['nullable', 'integer', 'min:0', 'max:100000']]);

        return $this->attempt(fn () => $this->cancellations->request($order, $data['reason'], AdminAccess::user(), true, $data['units'] ?? []),
            fn (OrderCancellation $cancellation) => redirect()->route('admin.sales.cancellations.show', $cancellation)->with('success', 'Cancellation request opened. Nothing has changed yet: approve it to cancel.'));
    }

    public function approve(OrderCancellation $cancellation): RedirectResponse
    {
        return $this->attempt(fn () => $this->cancellations->approve($cancellation, AdminAccess::user()), fn (OrderCancellation $done) => $this->outcome($done));
    }

    public function reject(Request $request, OrderCancellation $cancellation): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'Tell the customer why.']);

        return $this->attempt(fn () => $this->cancellations->reject($cancellation, AdminAccess::user(), $data['note']), fn () => back()->with('success', 'Request rejected. The order goes on as before.'));
    }

    /** After a lost answer from NimbusPost: ask what the shipment is now, and cancel it again if it is still booked. */
    public function recover(OrderCancellation $cancellation): RedirectResponse
    {
        return $this->attempt(fn () => $this->cancellations->recover($cancellation, retry: true), fn (OrderCancellation $done) => $this->outcome($done));
    }

    private function outcome(OrderCancellation $cancellation): RedirectResponse
    {
        return match ($cancellation->status) {
            OrderCancellation::APPROVED => back()->with('success', $cancellation->scope === 'partial' ? 'The items are cancelled and back in stock.' : 'The order is cancelled and its items are back in stock.'),
            OrderCancellation::PROCESSING => back()->with('warning', 'NimbusPost did not confirm the cancellation of the shipment. The order is not cancelled yet: use "Check with NimbusPost" in a few minutes.'),
            default => back()->with('error', $cancellation->decision_note ?: 'The request is open again. Nothing was cancelled.'),
        };
    }

    private function attempt(callable $work, callable $then): RedirectResponse
    {
        try {
            return $then($work());
        } catch (NotAllowed $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }
}
