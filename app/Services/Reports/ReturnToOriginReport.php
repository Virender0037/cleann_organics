<?php

namespace App\Services\Reports;

use App\Models\Shipment;
use App\Support\Money;

class ReturnToOriginReport extends Report
{
    public const STATUSES = [Shipment::RTO, Shipment::RTO_IN_TRANSIT, Shipment::RTO_DELIVERED];

    public string $title = 'Returned to origin';

    public string $subtitle = 'Parcels the courier could not deliver and is sending back';

    public ?string $searchFor = 'Order, customer, AWB or courier';

    public string $note = 'Taken from the last status the courier reported. The courier returns the parcel, but stock changes only when staff cancel or adjust it. Dates are the day the shipment was created.';

    public function selects(): array
    {
        return [
            'status' => ['Status', array_combine(self::STATUSES, array_map(Shipment::statusLabel(...), self::STATUSES))],
            'type' => ['Payment', ['prepaid' => 'Prepaid', 'cod' => 'Cash on Delivery']],
        ];
    }

    public function query()
    {
        return $this->searchOrder($this->between(Shipment::query()->with(['order.user:id,name']), 'shipments.created_at')->whereIn('shipments.status', self::STATUSES)
            ->when($this->filter('status'), fn ($query, $status) => $query->where('shipments.status', $status))
            ->when($this->filter('type'), fn ($query, $type) => $query->where('payment_type', $type)),
            fn ($query, $like) => $query->orWhere('awb_number', 'like', $like)->orWhere('courier_name', 'like', $like))->orderByDesc('shipments.id');
    }

    public function columns(): array
    {
        return [
            'order_number' => ['Order', 'order', fn (Shipment $s) => $s->order],
            'customer' => ['Customer', 'text', fn (Shipment $s) => $s->order?->user?->name],
            'awb' => ['AWB', 'text', fn (Shipment $s) => $s->awb_number],
            'courier' => ['Courier', 'text', fn (Shipment $s) => $s->courier_name],
            'status' => ['Status', 'text', fn (Shipment $s) => Shipment::statusLabel($s->status)],
            'payment_type' => ['Payment', 'text', fn (Shipment $s) => $s->payment_type === 'cod' ? 'Cash on Delivery' : 'Prepaid'],
            'order_total' => ['Order total', 'money', fn (Shipment $s) => $s->order ? Money::paise($s->order->grand_total) : null],
            'payment' => ['Order payment', 'status', fn (Shipment $s) => $s->order?->payment_status],
            'booked' => ['Booked', 'date', fn (Shipment $s) => $s->booked_at],
        ];
    }

    public function summary(): array
    {
        $counts = $this->query()->reorder()->setEagerLoads([])->toBase()->selectRaw('shipments.status, COUNT(*) as number')->groupBy('shipments.status')->pluck('number', 'status');
        $all = (int) $this->between(Shipment::query(), 'shipments.created_at')->whereNotNull('booked_at')->count();

        return [
            ['Parcels returned', number_format((int) $counts->sum()), 'of '.number_format($all).' booked in this period'],
            ['On the way back', number_format((int) ($counts[Shipment::RTO] ?? 0) + (int) ($counts[Shipment::RTO_IN_TRANSIT] ?? 0))],
            ['Back with you', number_format((int) ($counts[Shipment::RTO_DELIVERED] ?? 0))],
        ];
    }
}
