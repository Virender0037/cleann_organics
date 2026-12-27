<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesReportFilters;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\CsvExporter;
use App\Support\Money;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Payment-transaction report. Every financial total is SUM(payments.amount)
 * for the given status — never Order.grand_total. Refunds come from the refund
 * records: only processed ones reduce the net amount.
 */
class PaymentsReportController extends Controller
{
    use HandlesReportFilters;

    private const STATUSES = ['pending', 'paid', 'failed', 'rejected', 'refunded'];

    private const PAYMENT_METHODS = ['cod', 'upi', 'manual_upi', 'bank_transfer', 'razorpay'];

    public function index(Request $request): View
    {
        $this->validatePaymentFilters($request);

        $base = $this->baseQuery($request);

        $totals = (clone $base)->whereNotIn('payments.id', Payment::testMode()->select('payments.id'))->selectRaw("
            COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END), 0) as collected,
            COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) as pending,
            COALESCE(SUM(CASE WHEN status = 'failed' THEN amount ELSE 0 END), 0) as failed,
            COALESCE(SUM(CASE WHEN status = 'refunded' THEN amount ELSE 0 END), 0) as refunded,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_count
        ")->first();

        // Refunds of exactly the payments counted above, whenever they were processed.
        $refunds = Refund::query()->genuine()->whereIn('payment_id', (clone $base)->select('payments.id'))
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? AND is_duplicate_payment = 0 THEN amount_paise ELSE 0 END), 0) as processed, COALESCE(SUM(CASE WHEN status IN (?, ?, ?) THEN amount_paise ELSE 0 END), 0) as waiting, COALESCE(SUM(CASE WHEN status = ? THEN amount_paise ELSE 0 END), 0) as failed',
                [Refund::PROCESSED, Refund::PENDING, Refund::APPROVED, Refund::PROCESSING, Refund::FAILED])->toBase()->first();
        $collected = Money::paise(round((float) $totals->collected, 2));

        $payments = $this->baseQuery($request)
            ->with(['order.user', 'refunds'])
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.reports.payments.index', [
            'payments' => $payments,
            'metrics' => [
                'collected' => (float) $totals->collected,
                'pending' => (float) $totals->pending,
                'failed' => (float) $totals->failed,
                'failed_count' => (int) $totals->failed_count,
                'refunded' => Money::float(Money::paise(round((float) $totals->refunded, 2)) + (int) $refunds->processed),
                'net' => Money::float($collected - (int) $refunds->processed),
                'refunds_waiting' => Money::float($refunds->waiting),
                'refunds_failed' => Money::float($refunds->failed),
            ],
            'statuses' => self::STATUSES,
            'paymentMethods' => self::PAYMENT_METHODS,
        ]);
    }

    public function export(Request $request, CsvExporter $exporter): StreamedResponse
    {
        $this->validatePaymentFilters($request);

        $rows = $this->baseQuery($request)
            ->with(['order.user', 'refunds'])
            ->reorder()
            ->lazyByIdDesc(500)
            ->map(fn (Payment $payment) => [
                $payment->order->order_number ?? null,
                $payment->transaction_id,
                $payment->order->user->name ?? null,
                $payment->order->user->email ?? null,
                $payment->payment_method,
                number_format((float) $payment->amount, 2, '.', ''),
                $payment->status,
                Money::rupees($payment->refundedPaise()),
                $payment->isTestMode() ? 'yes' : 'no',
                $payment->paid_at?->inStoreTime()->format('Y-m-d H:i'),
                $payment->created_at->inStoreTime()->format('Y-m-d'),
            ]);

        return $exporter->stream(
            'payments-report.csv',
            ['order_number', 'transaction_id', 'customer_name', 'customer_email', 'payment_method', 'amount', 'status', 'refunded', 'test_mode', 'paid_at', 'date'],
            $rows,
        );
    }

    private function validatePaymentFilters(Request $request): void
    {
        $this->validatedFilters($request, [
            'status' => ['nullable', 'in:'.implode(',', self::STATUSES)],
            'payment_method' => ['nullable', 'in:'.implode(',', self::PAYMENT_METHODS)],
        ]);
    }

    private function baseQuery(Request $request): Builder
    {
        // Payments default to the current calendar month (spec).
        [$from, $to] = $this->dateRange($request, defaultToCurrentMonth: true);

        return $this->applyDateRange(Payment::query(), $from, $to)
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search');
                $query->where(function ($query) use ($search) {
                    $query->where('transaction_id', 'like', "%{$search}%")
                        ->orWhereHas('order', fn ($q) => $q->where('order_number', 'like', "%{$search}%"))
                        ->orWhereHas('order.user', fn ($q) => $q
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('payment_method'), fn ($q) => $q->where('payment_method', $request->string('payment_method')));
    }
}
