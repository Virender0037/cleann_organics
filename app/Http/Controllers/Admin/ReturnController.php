<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateReturnStatusRequest;
use App\Models\Order;
use App\Models\ReturnEvidence;
use App\Models\ReturnRequest;
use App\Services\CsvExporter;
use App\Services\Orders\NotAllowed;
use App\Services\Orders\ReturnService;
use App\Support\AdminAccess;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReturnController extends Controller
{
    public function index(Request $request): View
    {
        $returns = $this->baseQuery($request)
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.sales.returns.index', compact('returns'));
    }

    public function report(Request $request): View
    {
        $returns = $this->baseQuery($request)
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $stats = [
            'total' => ReturnRequest::count(),
            'approved' => ReturnRequest::where('status', 'approved')->count(),
            'pending' => ReturnRequest::where('status', 'requested')->count(),
            'rejected' => ReturnRequest::where('status', 'rejected')->count(),
        ];

        return view('admin.reports.returns.index', compact('returns', 'stats'));
    }

    public function export(Request $request, CsvExporter $exporter): StreamedResponse
    {
        $returns = $this->baseQuery($request)
            ->reorder()
            ->lazyByIdDesc(500);

        $headers = ['id', 'return_number', 'order_number', 'customer_name', 'reason', 'refund_amount', 'status', 'date'];

        $rows = $returns->map(fn (ReturnRequest $return) => [
            $return->id,
            $return->return_number,
            $return->order->order_number ?? null,
            $return->user->name ?? null,
            $return->reason,
            $return->refund_amount,
            $return->status,
            $return->created_at->inStoreTime()->format('d M Y'),
        ]);

        return $exporter->stream('sales-returns.csv', $headers, $rows);
    }

    public function exportReport(Request $request, CsvExporter $exporter): StreamedResponse
    {
        $returns = $this->baseQuery($request)
            ->reorder()
            ->lazyByIdDesc(500);

        $headers = ['return_number', 'order_number', 'customer_name', 'reason', 'status', 'refund_amount'];

        $rows = $returns->map(fn (ReturnRequest $return) => [
            $return->return_number,
            $return->order->order_number ?? null,
            $return->user->name ?? null,
            $return->reason,
            $return->status,
            $return->refund_amount,
        ]);

        return $exporter->stream('returns-report.csv', $headers, $rows);
    }

    private function baseQuery(Request $request): Builder
    {
        return ReturnRequest::with(['order', 'user'])
            ->withCount('items')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(function ($query) use ($search) {
                    $query->where('return_number', 'like', "%{$search}%")
                        ->orWhereHas('order', fn ($query) => $query->where('order_number', 'like', "%{$search}%"))
                        ->orWhereHas('user', function ($query) use ($search) {
                            $query->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%");
                        });
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')));
    }

    public function show(ReturnRequest $return): View
    {
        $return->load(['order.payment', 'user', 'items.orderItem', 'evidence', 'refunds']);

        return view('admin.sales.returns.show', ['return' => $return]);
    }

    /** Step 1: find the customer's order. Step 2 (?order=): choose items. */
    public function create(Request $request, ReturnService $returns): View
    {
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $order = ctype_digit((string) $request->query('order')) ? Order::with(['user', 'items.product'])->find($request->query('order')) : null;
        $like = '%'.addcslashes(ltrim($search, '#'), '%_\\').'%';

        return view('admin.sales.returns.create', [
            'search' => $search,
            'orders' => $search === '' || $order ? collect() : Order::with('user')->where('order_status', 'delivered')
                ->where(fn ($query) => $query->where('order_number', 'like', $like)->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)))
                ->latest('id')->limit(20)->get(),
            'order' => $order,
            'eligibility' => $order ? $returns->eligibility($order) : [],
        ]);
    }

    public function store(Request $request, Order $order, ReturnService $returns): RedirectResponse
    {
        $data = $request->validate([
            'lines' => ['required', 'array', 'max:200'], 'lines.*.quantity' => ['nullable', 'integer', 'min:0', 'max:100000'], 'lines.*.reason' => ['nullable', 'string', 'max:300'],
            'reason' => ['required', 'string', 'max:1000'], 'internal_note' => ['nullable', 'string', 'max:1000'], 'customer_message' => ['nullable', 'string', 'max:500'],
            'override_reason' => ['nullable', 'string', 'min:5', 'max:500'],
            'photos' => ['nullable', 'array', 'max:'.ReturnService::EVIDENCE_LIMIT], 'photos.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:'.ReturnService::EVIDENCE_KB],
        ]);

        if (filled($data['override_reason'] ?? null)) {
            abort_unless(AdminAccess::allows('returns.override'), 403, 'Your role cannot make an exception to the return rules.');
        }

        return $this->attempt(
            fn () => $returns->request($order, $data['lines'], $data['reason'], $request->file('photos', []), ['staff' => AdminAccess::user()] + $data),
            fn (ReturnRequest $return) => redirect()->route('admin.sales.returns.show', $return)->with('success', 'Return opened. It still needs approval.'),
        );
    }

    public function review(ReturnRequest $return, ReturnService $returns): RedirectResponse
    {
        return $this->attempt(fn () => $returns->review($return), fn () => back()->with('success', 'Marked as under review.'));
    }

    public function updateStatus(UpdateReturnStatusRequest $request, ReturnRequest $return, ReturnService $returns): RedirectResponse
    {
        $by = AdminAccess::user();

        return $this->attempt(
            fn () => $request->status === 'approved' ? $returns->approve($return, $by) : $returns->reject($return, $by, (string) $request->input('note')),
            fn () => back()->with('success', 'Return marked as '.$request->status.'.'),
        );
    }

    public function logistics(Request $request, ReturnRequest $return, ReturnService $returns): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:pickup_pending,picked_up,in_transit,received'], 'courier_name' => ['nullable', 'string', 'max:100'], 'courier_reference' => ['nullable', 'string', 'max:100'], 'pickup_date' => ['nullable', 'date_format:Y-m-d']]);

        return $this->attempt(fn () => $returns->logistics($return, $data['status'], collect($data)->except('status')->all()), fn () => back()->with('success', 'Return updated.'));
    }

    public function inspect(Request $request, ReturnRequest $return, ReturnService $returns): RedirectResponse
    {
        $data = $request->validate(['items' => ['required', 'array'], 'items.*.accepted' => ['required', 'integer', 'min:0'], 'items.*.restock' => ['required', 'integer', 'min:0'], 'items.*.note' => ['nullable', 'string', 'max:500'], 'inspection_note' => ['nullable', 'string', 'max:1000']]);

        return $this->attempt(fn () => $returns->inspect($return, AdminAccess::user(), $data['items'], $data['inspection_note'] ?? null), fn () => back()->with('success', 'Inspection saved. Units fit for sale are back in stock.'));
    }

    public function refund(ReturnRequest $return, ReturnService $returns): RedirectResponse
    {
        return $this->attempt(fn () => $returns->requestRefund($return, AdminAccess::user()), fn () => back()->with('success', 'Refund requested. It needs approval before any money moves.'));
    }

    public function close(ReturnRequest $return, ReturnService $returns): RedirectResponse
    {
        return $this->attempt(fn () => $returns->close($return), fn () => back()->with('success', 'Return closed.'));
    }

    public function evidence(ReturnRequest $return, ReturnEvidence $evidence, ReturnService $returns)
    {
        abort_unless($evidence->return_id === $return->id, 404);

        return $returns->photo($evidence);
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
