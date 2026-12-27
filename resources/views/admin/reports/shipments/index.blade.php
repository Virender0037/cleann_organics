<x-admin-layout title="Shipment report">
    <main id="ap-main" class="pc-container-edit">
        <x-admin.breadcrumb :items="[['label' => 'Reports'], ['label' => 'Shipment report']]" />
        <x-admin.page-header title="Shipment report" subtitle="Courier shipments booked from this panel">
            <x-slot:actions>
                @adminroute('admin.reports.shipments.export')<a href="{{ route('admin.reports.shipments.export', request()->query()) }}" class="btn btn-light-secondary"><i class="ph ph-download-simple me-1" aria-hidden="true"></i> Export CSV</a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>

        @include('admin.partials.alerts')
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        <div class="ap-kpis">
            <x-admin.kpi label="All attempts" :value="number_format($stats['total'])">Including failed ones</x-admin.kpi>
            <x-admin.kpi label="Before pickup" :value="number_format($stats['before_pickup'])">Booked, not collected</x-admin.kpi>
            <x-admin.kpi label="On the way" :value="number_format($stats['moving'])">With the courier</x-admin.kpi>
            <x-admin.kpi label="Delivered" :value="number_format($stats['delivered'])">Confirmed by tracking</x-admin.kpi>
            <x-admin.kpi label="Returning to you" :value="number_format($stats['returning'])">Not delivered (RTO)</x-admin.kpi>
            <x-admin.kpi label="Failed or cancelled" :value="number_format($stats['stopped'])">No parcel moved</x-admin.kpi>
        </div>

        <x-admin.table-card title="Shipments">
            <x-slot:toolbar>
                <x-admin.filter-toolbar action="{{ route('admin.reports.shipments.index') }}">
                    <div class="ap-filters__search">
                        <label for="f-search">Search</label>
                        <input type="search" id="f-search" name="search" class="form-control" value="{{ request('search') }}" placeholder="Order number, AWB or courier">
                    </div>
                    <div>
                        <label for="f-status">Status</label>
                        <select id="f-status" name="status" class="form-select">
                            <option value="">All</option>
                            @foreach ($statuses as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ \App\Models\Shipment::statusLabel($status) }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="f-from">From</label>
                        <input type="date" id="f-from" name="from" class="form-control" value="{{ request('from') }}">
                    </div>
                    <div>
                        <label for="f-to">To</label>
                        <input type="date" id="f-to" name="to" class="form-control" value="{{ request('to') }}">
                    </div>
                </x-admin.filter-toolbar>
            </x-slot:toolbar>

            <x-slot:head>
                <th>Order</th>
                <th>Courier</th>
                <th>AWB</th>
                <th>Status</th>
                <th>To collect</th>
                <th>Booked</th>
                <th>Delivered</th>
            </x-slot:head>
            @forelse ($shipments as $shipment)
                <tr>
                    <td>@if ($shipment->order)@adminroute('admin.sales.orders.show')<a href="{{ route('admin.sales.orders.show', $shipment->order) }}#fulfilment">@endadminroute<strong>#{{ $shipment->order->order_number }}</strong>@adminroute('admin.sales.orders.show')</a>@endadminroute<br><small class="text-muted">{{ $shipment->order->user->name ?? '' }}</small>@else—@endif</td>
                    <td>{{ $shipment->courier_name ?? '—' }}</td>
                    <td class="text-nowrap">{{ $shipment->awb_number ?? '—' }}</td>
                    <td>{{ $shipment->adminStatusLabel() }}@if ($shipment->failure_reason)<br><small class="text-muted">{{ $shipment->failure_reason }}</small>@endif</td>
                    <td class="text-nowrap">{{ (float) $shipment->cod_amount > 0 ? '₹'.number_format((float) $shipment->cod_amount, 2) : 'Prepaid' }}</td>
                    <td class="text-nowrap">{{ $shipment->booked_at?->inStoreTime()->format('d M Y') ?? '—' }}</td>
                    <td class="text-nowrap">{{ $shipment->delivered_at?->inStoreTime()->format('d M Y') ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7"><x-admin.empty-state icon="ph ph-truck">No shipments found. They appear here once you book one from an order.</x-admin.empty-state></td></tr>
            @endforelse
            <x-slot:pagination>{{ $shipments->links() }}</x-slot:pagination>
        </x-admin.table-card>
    </main>
</x-admin-layout>
