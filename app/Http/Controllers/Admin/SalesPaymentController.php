<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\CsvExporter;
use App\Services\Orders\NotAllowed;
use App\Services\Payment\ManualUpiPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesPaymentController extends Controller
{
    /** Offline payments an admin confirms by hand (bank statement / UPI reference). Verification gates shipping. */
    private const ADMIN_VERIFIED_METHODS = ['manual_upi', 'bank_transfer'];

    public function __construct(private readonly ManualUpiPaymentService $manualUpi) {}

    public function index(Request $request): View
    {
        $payments = Payment::with('order.user')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(function ($query) use ($search) {
                    $query->where('transaction_id', 'like', "%{$search}%")
                        ->orWhere('gateway_payment_id', 'like', "%{$search}%")
                        ->orWhere('gateway_order_id', 'like', "%{$search}%")
                        ->orWhere('upi_reference', 'like', "%{$search}%")
                        ->orWhereHas('order', function ($query) use ($search) {
                            $query->where('order_number', 'like', "%{$search}%")
                                ->orWhereHas('user', function ($query) use ($search) {
                                    $query->where('name', 'like', "%{$search}%")
                                        ->orWhere('email', 'like', "%{$search}%");
                                });
                        });
                });
            })
            ->when($request->filled('payment_method'), fn ($query) => $query->where('payment_method', $request->string('payment_method')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.sales.payments.index', compact('payments'));
    }

    public function export(Request $request, CsvExporter $exporter): StreamedResponse
    {
        $payments = Payment::with('order.user')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(function ($query) use ($search) {
                    $query->where('transaction_id', 'like', "%{$search}%")
                        ->orWhere('gateway_payment_id', 'like', "%{$search}%")
                        ->orWhere('gateway_order_id', 'like', "%{$search}%")
                        ->orWhere('upi_reference', 'like', "%{$search}%")
                        ->orWhereHas('order', function ($query) use ($search) {
                            $query->where('order_number', 'like', "%{$search}%")
                                ->orWhereHas('user', function ($query) use ($search) {
                                    $query->where('name', 'like', "%{$search}%")
                                        ->orWhere('email', 'like', "%{$search}%");
                                });
                        });
                });
            })
            ->when($request->filled('payment_method'), fn ($query) => $query->where('payment_method', $request->string('payment_method')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->reorder()
            ->lazyByIdDesc(500);

        $headers = ['id', 'order_number', 'customer_name', 'customer_email', 'transaction_id', 'payment_method', 'amount', 'status', 'paid_at'];

        $rows = $payments->map(fn (Payment $payment) => [
            $payment->id,
            $payment->order->order_number ?? null,
            $payment->order->user->name ?? null,
            $payment->order->user->email ?? null,
            $payment->transaction_id,
            $payment->payment_method,
            $payment->amount,
            $payment->status,
            $payment->paid_at?->inStoreTime()->format('d M Y H:i'),
        ]);

        return $exporter->stream('sales-payments.csv', $headers, $rows);
    }

    public function show(Payment $payment): View
    {
        $payment->load('order.user', 'audits');

        return view('admin.sales.payments.show', compact('payment'));
    }

    public function verify(Request $request, Payment $payment): RedirectResponse
    {
        if (! in_array($payment->payment_method, self::ADMIN_VERIFIED_METHODS, true)) {
            abort(404);
        }

        $validated = $request->validate([
            // A cash deposit or an unclear statement line has no reference: then the note has to say how it was checked.
            'reference' => ['nullable', 'string', 'max:100', Rule::requiredIf(fn () => $payment->payment_method === 'bank_transfer' && blank($request->input('admin_note')))],
            'admin_note' => ['nullable', 'string', 'max:500', 'required_if_accepted:separate_transfer'],
            'separate_transfer' => ['nullable', 'boolean'],
        ], [
            'reference.required' => 'Enter the reference from the bank statement. If there is none, write in the note how you checked the transfer.',
            'admin_note.required_if_accepted' => 'Write in the note why this is a separate transfer.',
        ]);

        try {
            $this->manualUpi->verify($payment, $validated['admin_note'] ?? null, $request->user(), $validated['reference'] ?? null, $request->boolean('separate_transfer'));
        } catch (NotAllowed $e) {
            return redirect()->route('admin.sales.payments.show', $payment)->withInput()->with('duplicate_reference', true)->withErrors(['reference' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.sales.payments.show', $payment)
            ->with('success', 'Payment marked as paid.');
    }

    /** Cash on Delivery only, and only once the order is delivered. The admin types the amount; it must match. */
    public function collect(Request $request, Payment $payment): RedirectResponse
    {
        $validated = $request->validate([
            'amount_received' => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);

        $refused = $this->manualUpi->recordCashReceived($payment, (string) $validated['amount_received'], $validated['admin_note'] ?? null, $request->user());

        return $refused === null
            ? back()->with('success', 'Cash recorded as received. This order now counts as revenue.')
            : back()->withInput()->with('error', $refused);
    }

    public function reject(Request $request, Payment $payment): RedirectResponse
    {
        if (! in_array($payment->payment_method, self::ADMIN_VERIFIED_METHODS, true)) {
            abort(404);
        }

        $validated = $request->validate([
            'admin_note' => ['required', 'string', 'max:500'],
        ]);

        $this->manualUpi->reject($payment, $validated['admin_note'], $request->user());

        return redirect()
            ->route('admin.sales.payments.show', $payment)
            ->with('success', 'Payment rejected — the customer can resubmit proof.');
    }

    /** Admin's view of a customer's submitted proof — gated by the whole admin route group's `superadmin` middleware. */
    public function proof(Payment $payment): StreamedResponse
    {
        return $this->manualUpi->streamProof($payment);
    }
}
