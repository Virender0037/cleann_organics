<x-admin-layout title="Stock movements">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Inventory'], ['label' => 'Stock movements']]" />
    <x-admin.page-header title="Stock movements" subtitle="Every change of stock since this history was installed, with the balance after it">
        <x-slot:actions>@adminroute('admin.inventory.movements.export')<a class="btn btn-light-secondary" href="{{ route('admin.inventory.movements.export', request()->query()) }}"><i class="ph ph-download-simple me-1" aria-hidden="true"></i> Export CSV</a>@endadminroute</x-slot:actions>
    </x-admin.page-header>
    @include('admin.partials.alerts')

    <x-admin.table-card title="Movements">
        <x-slot:toolbar>
            <x-admin.filter-toolbar action="{{ route('admin.inventory.movements.index') }}">
                <div class="col-md-3"><input type="search" name="search" class="form-control" aria-label="Product, SKU or person" placeholder="Product, SKU or person" maxlength="100" value="{{ is_string(request('search')) ? request('search') : '' }}"></div>
                <div class="col-md-3"><select name="type" class="form-select" aria-label="Type"><option value="">All types</option>@foreach (\App\Models\StockMovement::TYPES as $key => $label)<option value="{{ $key }}" @selected(request('type') === $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-2"><input type="date" name="from" class="form-control" aria-label="From date" value="{{ is_string(request('from')) ? request('from') : '' }}"></div>
                <div class="col-md-2"><input type="date" name="to" class="form-control" aria-label="To date" value="{{ is_string(request('to')) ? request('to') : '' }}"></div>
            </x-admin.filter-toolbar>
            <p>In: <strong>{{ number_format($totals->units_in) }}</strong> units · Out: <strong>{{ number_format($totals->units_out) }}</strong> units, for these filters.</p>
        </x-slot:toolbar>
        <x-slot:head><th>When</th>@isset($variant)@else<th>Product</th>@endisset<th>What</th><th class="text-end">Before</th><th class="text-end">Change</th><th class="text-end">After</th><th>Reason</th><th>By</th></x-slot:head>
        @forelse ($movements as $movement)
            <tr>
                <td class="text-nowrap">{{ $movement->created_at->inStoreTime()->format('d M Y, g:i A') }}</td>
                @isset($variant)@else<td>@adminroute('admin.inventory.movements.show')<a href="{{ route('admin.inventory.movements.show', $movement->product_variant_id) }}">@endadminroute{{ $movement->product_name ?? 'Deleted product' }}@adminroute('admin.inventory.movements.show')</a>@endadminroute<br><small class="text-muted">{{ $movement->sku }}</small></td>@endisset
                <td>{{ $movement->typeLabel() }}@if ($movement->order)<br><small class="text-muted">#{{ $movement->order->order_number }}</small>@endif</td>
                <td class="text-end">{{ number_format($movement->quantity_before) }}</td>
                <td class="text-end"><strong>{{ $movement->change > 0 ? '+' : '−' }}{{ number_format(abs($movement->change)) }}</strong></td>
                <td class="text-end">{{ number_format($movement->quantity_after) }}</td>
                <td>{{ $movement->reason ?? '—' }}</td>
                <td>{{ $movement->actor_name }}</td>
            </tr>
        @empty
            <tr><td colspan="8"><x-admin.empty-state>No stock movements.</x-admin.empty-state></td></tr>
        @endforelse
        <x-slot:pagination>{{ $movements->links() }}</x-slot:pagination>
    </x-admin.table-card>
</main>
</x-admin-layout>
