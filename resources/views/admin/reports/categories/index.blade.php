<x-admin-layout title="Category report">
    <main id="ap-main" class="pc-container-edit">
        <x-admin.breadcrumb :items="[['label' => 'Reports'], ['label' => 'Category report']]" />
        <x-admin.page-header title="Category report" subtitle="Units, orders and revenue per category, from paid orders">
            <x-slot:actions>
                @adminroute('admin.reports.categories.export')<a href="{{ route('admin.reports.categories.export', request()->query()) }}" class="btn btn-light-secondary"><i class="ph ph-download-simple me-1" aria-hidden="true"></i> Export CSV</a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>

        @include('admin.partials.alerts')
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        <x-admin.table-card title="Sales by category">
            <x-slot:toolbar>
                <x-admin.filter-toolbar action="{{ route('admin.reports.categories.index') }}">
                    <div class="ap-filters__search">
                        <label for="f-search">Search</label>
                        <input type="search" id="f-search" name="search" class="form-control" value="{{ request('search') }}" placeholder="Category name">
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
                <th>Category</th>
                <th class="text-end">Products sold</th>
                <th class="text-end">Units</th>
                <th class="text-end">Orders</th>
                <th class="text-end">Sales</th>
                <th class="text-end">Refunded</th>
                <th class="text-end">Revenue</th>
                <th class="text-end">Share</th>
            </x-slot:head>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->name ?? 'No category' }}</td>
                    <td class="text-end">{{ number_format($row->products) }}</td>
                    <td class="text-end">{{ number_format($row->units) }}</td>
                    <td class="text-end">{{ number_format($row->orders) }}</td>
                    <td class="text-end">₹{{ number_format($row->gross, 2) }}</td>
                    <td class="text-end">₹{{ number_format($row->refunded, 2) }}</td>
                    <td class="text-end">₹{{ number_format($row->revenue, 2) }}</td>
                    <td class="text-end">{{ $total > 0 ? number_format($row->revenue / $total * 100, 1).'%' : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8"><x-admin.empty-state icon="ph ph-chart-bar">No paid sales found for these filters.</x-admin.empty-state></td></tr>
            @endforelse
        </x-admin.table-card>
        <p class="ap-note">Sales are the item price × quantity of paid orders, before coupons and shipping. Refunded is the item price of what was paid back; a partial refund that names no item is spread over the items of its order. Revenue is sales minus refunded. Orders refunded in full are left out. Products use the category they are in today. Razorpay Test Mode orders are never counted.</p>
    </main>
</x-admin-layout>
