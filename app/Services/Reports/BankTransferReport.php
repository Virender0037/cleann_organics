<?php

namespace App\Services\Reports;

use App\Models\Payment;
use App\Models\PaymentAudit;
use App\Models\Refund;
use App\Services\Finance\OrderMoney;
use App\Support\Money;

class BankTransferReport extends Report
{
    public string $title = 'Bank transfers';

    public string $subtitle = 'Transfers that were verified, are waiting or were rejected';

    public ?string $searchFor = 'Order, customer or bank reference';

    public string $note = 'A transfer counts as received only after a staff member has verified it against the bank statement. The same bank reference cannot be credited to a second order by accident.';

    public function selects(): array
    {
        return [
            'status' => ['Status', ['pending' => 'Waiting', 'paid' => 'Verified', 'rejected' => 'Rejected', 'refunded' => 'Refunded (old)']],
            'dates' => ['Dates are', ['order' => 'When ordered', 'verified' => 'When verified']],
        ];
    }

    public function query()
    {
        return $this->searchOrder($this->between(Payment::query()->with(['order:id,order_number,user_id,order_status', 'order.user:id,name', 'audits', 'refunds'])->where('payments.payment_method', 'bank_transfer'),
            $this->filter('dates') === 'verified' ? 'payments.paid_at' : 'payments.created_at')
            ->when($this->filter('status'), fn ($query, $status) => $query->where('payments.status', $status)),
            fn ($query, $like) => $query->orWhere('transaction_id', 'like', $like))->orderByDesc('payments.id');
    }

    public function columns(): array
    {
        $decision = fn (Payment $p) => $p->audits->whereIn('action', [PaymentAudit::VERIFIED, PaymentAudit::REJECTED])->last();

        return [
            'order_number' => ['Order', 'order', fn (Payment $p) => $p->order],
            'customer' => ['Customer', 'text', fn (Payment $p) => $p->order?->user?->name],
            'amount' => ['Amount', 'money', fn (Payment $p) => Money::paise($p->amount)],
            'status' => ['Status', 'status', fn (Payment $p) => $p->status],
            'reference' => ['Bank reference', 'text', fn (Payment $p) => $p->transaction_id],
            'ordered' => ['Ordered', 'date', fn (Payment $p) => $p->created_at],
            'verified' => ['Verified', 'date', fn (Payment $p) => $p->paid_at],
            'decided_by' => ['Decided by', 'text', fn (Payment $p) => $decision($p)?->admin_name],
            'refunded' => ['Refunded', 'money', fn (Payment $p) => (int) $p->refunds->where('status', Refund::PROCESSED)->sum('amount_paise')],
        ];
    }

    public function summary(): array
    {
        $sums = $this->query()->reorder()->setEagerLoads([])->toBase()->selectRaw('payments.status, SUM('.OrderMoney::paise('payments.amount').') as paise')->groupBy('payments.status')->pluck('paise', 'status');
        $back = (int) Refund::processed()->genuine()->whereIn('payment_id', $this->query()->reorder()->setEagerLoads([])->select('payments.id'))->sum('amount_paise');

        return [
            ['Verified', Money::show((int) ($sums['paid'] ?? 0)), 'Received in the bank'],
            ['Paid back', Money::show($back), 'Processed refunds'],
            ['Waiting', Money::show((int) ($sums['pending'] ?? 0)), 'Not verified yet'],
            ['Rejected', Money::show((int) ($sums['rejected'] ?? 0)), 'No matching transfer found'],
        ];
    }
}
