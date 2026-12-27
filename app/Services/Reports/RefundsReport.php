<?php

namespace App\Services\Reports;

use App\Models\Refund;
use App\Services\Finance\Ledger;
use App\Support\Money;

class RefundsReport extends Report
{
    public string $title = 'Refunds';

    public string $subtitle = 'Every refund with its amount, reason and progress';

    public ?string $searchFor = 'Refund, order, customer or reference';

    public string $note = 'Only processed refunds reduce revenue. Refunds of Razorpay Test Mode payments are listed and marked, but never added to a total. Orders that were marked refunded before refunds had their own records are in the money in and out report, not here.';

    public function selects(): array
    {
        return [
            'status' => ['Status', Refund::STATUSES],
            'source' => ['Reason', Refund::SOURCES],
            'method' => ['Payment method', Ledger::METHODS],
            'dates' => ['Dates are', ['requested' => 'When requested', 'processed' => 'When processed']],
        ];
    }

    public function query()
    {
        return $this->searchOrder($this->between(Refund::query()->with(['order:id,order_number,user_id', 'order.user:id,name', 'payment:id,payment_method']), $this->filter('dates') === 'processed' ? 'refunds.processed_at' : 'refunds.created_at')
            ->when($this->filter('status'), fn ($query, $status) => $query->where('refunds.status', $status))
            ->when($this->filter('source'), fn ($query, $source) => $query->where('refunds.source', $source))
            ->when($this->filter('method'), fn ($query, $method) => $query->whereHas('payment', fn ($payment) => $payment->where('payment_method', $method))),
            fn ($query, $like) => $query->orWhere('refund_number', 'like', $like)->orWhere('payout_reference', 'like', $like)->orWhere('gateway_refund_id', 'like', $like)
        )->orderByDesc('refunds.id');
    }

    public function columns(): array
    {
        return [
            'refund' => ['Refund', 'text', fn (Refund $r) => $r->refund_number],
            'order_number' => ['Order', 'order', fn (Refund $r) => $r->order],
            'customer' => ['Customer', 'text', fn (Refund $r) => $r->order?->user?->name],
            'reason' => ['Reason', 'text', fn (Refund $r) => Refund::SOURCES[$r->source] ?? $r->source],
            'payment_method' => ['Paid by', 'text', fn (Refund $r) => Ledger::METHODS[$r->payment?->payment_method] ?? $r->payment?->payment_method],
            'amount' => ['Amount', 'money', fn (Refund $r) => $r->amount_paise],
            'status' => ['Status', 'status', fn (Refund $r) => $r->status],
            'test_mode' => ['Test', 'text', fn (Refund $r) => $r->is_test ? 'Test' : 'No'],
            'requested' => ['Requested', 'date', fn (Refund $r) => $r->created_at],
            'processed' => ['Processed', 'date', fn (Refund $r) => $r->processed_at],
            'reference' => ['Reference', 'text', fn (Refund $r) => $r->gateway_refund_id ?? $r->payout_reference],
        ];
    }

    public function summary(): array
    {
        $sums = $this->query()->reorder()->setEagerLoads([])->genuine()->toBase()->selectRaw('refunds.status, SUM(refunds.amount_paise) as paise, COUNT(*) as number')->groupBy('refunds.status')->get()->keyBy('status');
        $box = function (string $label, array $statuses, string $note) use ($sums) {
            $rows = $sums->only($statuses);

            return [$label, Money::show((int) $rows->sum('paise')), $rows->sum('number').' '.($rows->sum('number') == 1 ? 'refund' : 'refunds').'. '.$note];
        };

        return [
            $box('Processed', [Refund::PROCESSED], 'Taken off revenue'),
            $box('Waiting', [Refund::PENDING, Refund::APPROVED, Refund::PROCESSING], 'Not yet paid back'),
            $box('Failed', [Refund::FAILED], 'Nothing was paid back'),
            $box('Rejected', [Refund::REJECTED], 'Not approved'),
        ];
    }
}
