<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesReportFilters;
use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Services\CsvExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Courier shipments as stored here. Nothing is fetched from NimbusPost to build it. */
class ShipmentsReportController extends Controller
{
    use HandlesReportFilters;

    public const STATUSES = [
        Shipment::CREATING, Shipment::CREATION_UNCONFIRMED, Shipment::FAILED, Shipment::BOOKED, Shipment::PENDING_PICKUP,
        Shipment::IN_TRANSIT, Shipment::OUT_FOR_DELIVERY, Shipment::EXCEPTION, Shipment::DELIVERED,
        Shipment::RTO, Shipment::RTO_IN_TRANSIT, Shipment::RTO_DELIVERED, Shipment::CANCELLED,
    ];

    public function index(Request $request): View
    {
        $counts = $this->query($request)->reorder()->selectRaw('status, COUNT(*) as total')->groupBy('status')->toBase()->pluck('total', 'status');
        $sum = fn (array $statuses) => (int) collect($statuses)->sum(fn ($status) => $counts[$status] ?? 0);

        return view('admin.reports.shipments.index', [
            'shipments' => $this->query($request)->with('order.user')->paginate(20)->withQueryString(),
            'statuses' => self::STATUSES,
            'stats' => [
                'total' => (int) $counts->sum(),
                'before_pickup' => $sum([Shipment::CREATING, Shipment::CREATION_UNCONFIRMED, Shipment::BOOKED, Shipment::PENDING_PICKUP]),
                'moving' => $sum([Shipment::IN_TRANSIT, Shipment::OUT_FOR_DELIVERY, Shipment::EXCEPTION]),
                'delivered' => $sum([Shipment::DELIVERED]),
                'returning' => $sum([Shipment::RTO, Shipment::RTO_IN_TRANSIT, Shipment::RTO_DELIVERED]),
                'stopped' => $sum(Shipment::RELEASED),
            ],
        ]);
    }

    public function export(Request $request, CsvExporter $exporter): StreamedResponse
    {
        $date = fn ($value) => $value?->inStoreTime()->format('Y-m-d H:i');

        return $exporter->stream(
            'shipments-report.csv',
            ['order_number', 'status', 'courier', 'awb_number', 'payment_type', 'cod_amount', 'weight_grams', 'created', 'booked', 'delivered', 'cancelled'],
            $this->query($request)->with('order')->lazy(200)->map(fn (Shipment $shipment) => [
                $shipment->order?->order_number, $shipment->adminStatusLabel(), $shipment->courier_name, $shipment->awb_number,
                $shipment->payment_type, $shipment->cod_amount, $shipment->package_weight_grams,
                $date($shipment->created_at), $date($shipment->booked_at), $date($shipment->delivered_at), $date($shipment->cancelled_at),
            ]),
        );
    }

    private function query(Request $request): Builder
    {
        $this->validatedFilters($request, ['status' => ['nullable', 'in:'.implode(',', self::STATUSES)]]);
        [$from, $to] = $this->dateRange($request, defaultToCurrentMonth: false);

        return $this->applyDateRange(Shipment::query(), $from, $to)
            ->when($request->filled('status'), fn ($query) => $query->where('status', (string) $request->input('status')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $like = '%'.$request->string('search').'%';
                $query->where(fn ($query) => $query->where('awb_number', 'like', $like)
                    ->orWhere('courier_name', 'like', $like)
                    ->orWhereHas('order', fn ($order) => $order->where('order_number', 'like', $like)));
            })
            ->latest('id');
    }
}
