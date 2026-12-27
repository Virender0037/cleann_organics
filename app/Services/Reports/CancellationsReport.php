<?php

namespace App\Services\Reports;

use App\Models\OrderCancellation;
use App\Support\Money;

class CancellationsReport extends Report
{
    public const STATUSES = ['requested' => 'Requested', 'processing' => 'Waiting for the courier', 'approved' => 'Approved', 'rejected' => 'Rejected'];

    public string $title = 'Cancellation requests';

    public string $subtitle = 'Who asked to cancel, why, and what was decided';

    public string $note = 'Requests made since cancellations are recorded one by one. For every cancelled order, also older ones, see the cancelled orders report.';

    public function selects(): array
    {
        return ['status' => ['Status', self::STATUSES], 'scope' => ['What', ['full' => 'Whole order', 'partial' => 'Some items']], 'by' => ['Asked by', ['customer' => 'Customer', 'staff' => 'Staff']]];
    }

    public function query()
    {
        return $this->searchOrder($this->between(OrderCancellation::query()->with(['order:id,order_number,user_id', 'order.user:id,name', 'items']), 'order_cancellations.created_at')
            ->when($this->filter('status'), fn ($query, $status) => $query->where('order_cancellations.status', $status))
            ->when($this->filter('scope'), fn ($query, $scope) => $query->where('scope', $scope))
            ->when($this->filter('by'), fn ($query, $by) => $query->where('requested_by_type', $by)))->orderByDesc('order_cancellations.id');
    }

    public function columns(): array
    {
        return [
            'order_number' => ['Order', 'order', fn (OrderCancellation $c) => $c->order],
            'customer' => ['Customer', 'text', fn (OrderCancellation $c) => $c->order?->user?->name],
            'requested' => ['Requested', 'date', fn (OrderCancellation $c) => $c->created_at],
            'what' => ['What', 'text', fn (OrderCancellation $c) => $c->scope === 'full' ? 'Whole order' : $c->items->sum('quantity').' units'],
            'asked_by' => ['Asked by', 'text', fn (OrderCancellation $c) => $c->requested_by_type === 'staff' ? ($c->requester_name ?? 'Staff') : 'Customer'],
            'reason' => ['Reason', 'text', fn (OrderCancellation $c) => $c->reason],
            'status' => ['Status', 'status', fn (OrderCancellation $c) => $c->status],
            'decided' => ['Decided', 'date', fn (OrderCancellation $c) => $c->decided_at],
            'decided_by' => ['By', 'text', fn (OrderCancellation $c) => $c->decider_name],
            'refund' => ['Refund asked', 'money', fn (OrderCancellation $c) => $c->refund_paise],
        ];
    }

    public function summary(): array
    {
        $sums = $this->query()->reorder()->setEagerLoads([])->toBase()->selectRaw('order_cancellations.status, COUNT(*) as number, SUM(refund_paise) as paise')->groupBy('order_cancellations.status')->get()->keyBy('status');
        $count = fn (string ...$statuses) => number_format((int) $sums->only($statuses)->sum('number'));

        return [
            ['Requests', $count(...array_keys(self::STATUSES))],
            ['Approved', $count('approved')],
            ['Rejected', $count('rejected')],
            ['Open', $count('requested', 'processing'), 'Need a decision or the courier'],
            ['Refund amount', Money::show((int) $sums->sum('paise')), 'Asked for through these requests'],
        ];
    }
}
