<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\CsvExporter;
use App\Services\Orders\NotAllowed;
use App\Services\Orders\OrderPolicies;
use App\Services\Orders\RefundService;
use App\Support\AdminAccess;
use App\Support\ConfirmsAdminPassword;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RefundController extends Controller
{
    use ConfirmsAdminPassword;

    public const PAYOUT_METHODS = ['bank_transfer' => 'Bank transfer', 'upi' => 'UPI', 'cash' => 'Cash', 'cheque' => 'Cheque'];

    public function __construct(private RefundService $refunds) {}

    public function index(Request $request): View
    {
        return view('admin.sales.refunds.index', ['refunds' => $this->filtered($request)->with(['order.user', 'payment'])->latest('id')->paginate(20)->withQueryString()]);
    }

    public function export(Request $request, CsvExporter $exporter): StreamedResponse
    {
        $time = fn ($at) => $at?->inStoreTime()->format('Y-m-d H:i');

        return $exporter->stream('refunds.csv', ['refund_number', 'order_number', 'amount', 'status', 'source', 'channel', 'test_mode', 'requested_at', 'approved_at', 'sent_at', 'processed_at', 'reference', 'reason'],
            $this->filtered($request)->with('order:id,order_number')->lazyByIdDesc(500)->map(fn (Refund $refund) => [
                $refund->refund_number, $refund->order->order_number, Money::rupees($refund->amount_paise), $refund->status, $refund->source, $refund->channel, $refund->is_test ? 'yes' : 'no',
                $time($refund->created_at), $time($refund->approved_at), $time($refund->sent_at), $time($refund->processed_at), $refund->gateway_refund_id ?? $refund->payout_reference, $refund->reason,
            ]));
    }

    public function show(Refund $refund, OrderPolicies $policies): View
    {
        return view('admin.sales.refunds.show', ['refund' => $refund->load(['order.user', 'payment', 'events', 'returnRequest', 'cancellation']), 'policies' => $policies]);
    }

    public function store(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'reason' => ['required', 'string', 'max:500'],
            'request_key' => ['required', 'uuid'], // made with the form, so a double click is one refund
            'gateway_payment_id' => ['nullable', 'string', 'max:60'],
        ], ['amount.regex' => 'Enter an amount in rupees, for example 100 or 99.50.']);
        $duplicate = $data['gateway_payment_id'] ?? null;

        return $this->attempt(
            fn () => $this->refunds->request($payment, Money::paise($data['amount']), $duplicate ? 'duplicate_payment' : 'manual', $data['reason'], 'staff:'.$data['request_key'], AdminAccess::user(), ['gateway_payment_id' => $duplicate]),
            'Refund requested. It needs approval before any money moves.',
        );
    }

    public function approve(Request $request, Refund $refund): RedirectResponse
    {
        $this->confirmAdminPassword($request);

        return $this->attempt(fn () => $this->refunds->approve($refund, AdminAccess::user()), 'Refund approved. No money has moved yet.');
    }

    public function reject(Request $request, Refund $refund): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'Enter a reason.']);
        $this->confirmAdminPassword($request);

        return $this->attempt(fn () => $this->refunds->reject($refund, AdminAccess::user(), $data['note']), 'Refund rejected.');
    }

    public function send(Request $request, Refund $refund): RedirectResponse
    {
        $this->confirmAdminPassword($request);

        return $this->attempt(fn () => $this->refunds->send($refund, AdminAccess::user()));
    }

    public function payout(Request $request, Refund $refund): RedirectResponse
    {
        $data = $request->validate(['payout_method' => ['required', 'in:'.implode(',', array_keys(self::PAYOUT_METHODS))], 'payout_reference' => ['required', 'string', 'min:3', 'max:100']]);
        $this->confirmAdminPassword($request);

        return $this->attempt(fn () => $this->refunds->recordPayout($refund, AdminAccess::user(), $data['payout_method'], $data['payout_reference']));
    }

    public function check(Refund $refund): RedirectResponse
    {
        return $this->attempt(fn () => $this->refunds->check($refund, AdminAccess::user()));
    }

    private function filtered(Request $request): Builder
    {
        $filters = $request->validate(['status' => ['nullable', 'in:'.implode(',', array_keys(Refund::STATUSES))], 'source' => ['nullable', 'in:'.implode(',', array_keys(Refund::SOURCES))], 'search' => ['nullable', 'string', 'max:100']]);

        return Refund::query()
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['source'] ?? null, fn ($query, $source) => $query->where('source', $source))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $like = '%'.addcslashes(trim($search), '%_\\').'%';
                $query->where(fn ($query) => $query->where('refund_number', 'like', $like)->orWhere('gateway_refund_id', 'like', $like)->orWhere('payout_reference', 'like', $like)->orWhereHas('order', fn ($order) => $order->where('order_number', 'like', $like)));
            });
    }

    private function attempt(callable $work, ?string $message = null): RedirectResponse
    {
        try {
            $refund = $work();
        } catch (NotAllowed $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        [$kind, $text] = $message !== null ? ['success', $message] : match (true) {
            $refund->status === Refund::PROCESSED => ['success', 'The refund is processed.'],
            $refund->status === Refund::APPROVED => ['success', 'Razorpay does not have this refund, so it was not made. You can send it again.'],
            $refund->status === Refund::FAILED => ['error', 'The refund was not made: '.$refund->failure_reason],
            $refund->outcome_unknown => ['warning', 'Razorpay did not confirm. The refund may or may not have been made: use "Check with Razorpay" in a few minutes. Do not refund it another way meanwhile.'],
            default => ['success', 'Razorpay accepted the refund and is processing it.'],
        };

        return redirect()->route('admin.sales.refunds.show', $refund)->with($kind, $text);
    }
}
