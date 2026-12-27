<?php

namespace App\Services\Reports;

use App\Models\ReturnItem;
use App\Support\Money;

class ReturnInspectionReport extends Report
{
    public string $title = 'Return inspections';

    public string $subtitle = 'What came back, what was accepted and what went back into stock';

    public ?string $searchFor = 'Return, order or product';

    public string $note = 'Dates are the day the return was opened. Units go back into stock only when the inspection says so.';

    public function selects(): array
    {
        return ['state' => ['Inspection', ['done' => 'Inspected', 'waiting' => 'Received, not inspected']]];
    }

    public function query()
    {
        return ReturnItem::query()->with(['returnRequest.order:id,order_number', 'orderItem:id,product_name,variant_sku'])
            ->whereHas('returnRequest', fn ($query) => $this->between($query, 'returns.created_at')
                ->when($this->filter('state') === 'done', fn ($query) => $query->whereNotNull('inspected_at'))
                ->when($this->filter('state') === 'waiting', fn ($query) => $query->where('status', 'received')))
            ->when($this->filter('search'), fn ($query, $search) => $query->where(fn ($query) => $query
                ->whereHas('orderItem', fn ($item) => $item->where('product_name', 'like', $this->like($search)))
                ->orWhereHas('returnRequest', fn ($return) => $return->where('return_number', 'like', $this->like($search))
                    ->orWhereHas('order', fn ($order) => $order->where('order_number', 'like', $this->like($search))))))
            ->orderByDesc('return_items.id');
    }

    public function columns(): array
    {
        return [
            'return_number' => ['Return', 'text', fn (ReturnItem $i) => $i->returnRequest?->return_number],
            'order_number' => ['Order', 'order', fn (ReturnItem $i) => $i->returnRequest?->order],
            'product' => ['Product', 'text', fn (ReturnItem $i) => $i->orderItem?->product_name ?? 'Removed product'],
            'sku' => ['SKU', 'text', fn (ReturnItem $i) => $i->orderItem?->variant_sku],
            'status' => ['Status', 'status', fn (ReturnItem $i) => $i->returnRequest?->status],
            'returned' => ['Returned', 'number', fn (ReturnItem $i) => $i->quantity],
            'accepted' => ['Accepted', 'number', fn (ReturnItem $i) => $i->accepted_quantity],
            'restocked' => ['Back in stock', 'number', fn (ReturnItem $i) => $i->restocked_quantity],
            'refund_value' => ['Refund value', 'money', fn (ReturnItem $i) => $i->accepted_quantity === null ? null : Money::paise($i->refund_amount)],
            'condition' => ['Condition', 'text', fn (ReturnItem $i) => $i->condition_note],
            'inspected' => ['Inspected', 'date', fn (ReturnItem $i) => $i->returnRequest?->inspected_at],
            'inspected_by' => ['By', 'text', fn (ReturnItem $i) => $i->returnRequest?->inspector_name],
        ];
    }

    public function summary(): array
    {
        $row = $this->query()->reorder()->setEagerLoads([])->toBase()->selectRaw('COALESCE(SUM(quantity), 0) as returned, COALESCE(SUM(CASE WHEN accepted_quantity IS NOT NULL THEN quantity ELSE 0 END), 0) as inspected, COALESCE(SUM(accepted_quantity), 0) as accepted, COALESCE(SUM(restocked_quantity), 0) as restocked')->first();

        return [
            ['Units in returns', number_format((int) $row->returned)],
            ['Accepted', number_format((int) $row->accepted), 'of '.number_format((int) $row->inspected).' inspected'],
            ['Refused', number_format((int) $row->inspected - (int) $row->accepted)],
            ['Back in stock', number_format((int) $row->restocked)],
        ];
    }
}
