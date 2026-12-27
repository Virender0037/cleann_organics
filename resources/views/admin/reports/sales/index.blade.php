<x-admin-layout title="Sales Report">
<main id="ap-main" class="pc-container-edit admin-content-padded">

    <x-admin.breadcrumb :items="[['label' => 'Reports'], ['label' => 'Sales Report']]" />
    <x-admin.page-header title="Sales Report" subtitle="Order value, money received, refunds and net revenue for the selected period">
        <x-slot:actions>
            @adminroute('admin.reports.sales.export')<a href="{{ route('admin.reports.sales.export', request()->query()) }}" class="btn btn-light-secondary">
                <i class="ph ph-download-simple me-1"></i>Export
            </a>@endadminroute
        </x-slot:actions>
    </x-admin.page-header>


    @include('admin.partials.alerts')

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <x-admin.filter-toolbar action="{{ route('admin.reports.sales.index') }}">
        <div class="col-md-3">
            <label for="fld-from" class="form-label">From</label>
            <input id="fld-from" aria-label="From date" type="date" name="from" class="form-control" value="{{ request('from') }}">
        </div>

        <div class="col-md-3">
            <label for="fld-to" class="form-label">To</label>
            <input id="fld-to" aria-label="To date" type="date" name="to" class="form-control" value="{{ request('to') }}">
        </div>

        <div class="col-md-3">
            <label for="fld-payment-method" class="form-label">Payment Method</label>
            <select id="fld-payment-method" name="payment_method" class="form-select" aria-label="Filter by Methods">
                <option value="">All Methods</option>
                @foreach ($paymentMethods as $method)
                    <option value="{{ $method }}" @selected(request('payment_method') === $method)>
                        {{ ucwords(str_replace('_', ' ', $method)) }}
                    </option>
                @endforeach
            </select>
        </div>

        <x-slot:submit>
            <label class="form-label d-none d-md-block">&nbsp;</label>
            <button type="submit" class="btn btn-primary w-100">Filter</button>
        </x-slot:submit>
    </x-admin.filter-toolbar>

    <p class="text-muted">
        Period:
        {{ $from ? $from->inStoreTime()->format('d M Y') : 'Beginning' }}
        &ndash;
        {{ $to ? $to->inStoreTime()->format('d M Y') : 'Today' }}
    </p>

    @php $rupee = fn ($value) => '₹'.number_format((float) $value, 2); @endphp
    <div class="ap-kpis">
        <x-admin.kpi label="Placed order value" :value="$rupee($metrics['placed_order_value'])">Orders not cancelled, paid or not</x-admin.kpi>
        <x-admin.kpi label="Collected" :value="$rupee($metrics['collected'])">Received for these orders</x-admin.kpi>
        <x-admin.kpi label="Refunded" :value="$rupee($metrics['refunded_value'])">Processed refunds. {{ $rupee($metrics['refunds_waiting']) }} waiting</x-admin.kpi>
        <x-admin.kpi label="Net revenue" :value="$rupee($metrics['paid_revenue'])">Collected minus refunded</x-admin.kpi>
        <x-admin.kpi label="Paid orders" :value="number_format($metrics['paid_orders'])">Not refunded in full</x-admin.kpi>
        <x-admin.kpi label="Average paid order" :value="$rupee($metrics['average_order_value'])">Net revenue ÷ paid orders</x-admin.kpi>
    </div>

    <div class="card mb-4">
        <div class="card-header"><h2 class="h5">How net revenue is made up</h2></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <tbody>
                        <tr><td>Items</td><td class="text-end">{{ $rupee($breakdown['subtotal']) }}</td></tr>
                        <tr><td>Coupons and discounts</td><td class="text-end">&minus;{{ $rupee($breakdown['discount_amount']) }}</td></tr>
                        <tr><td>Shipping</td><td class="text-end">{{ $rupee($breakdown['shipping_amount']) }}</td></tr>
                        <tr><td>Tax recorded on these orders</td><td class="text-end">{{ $rupee($breakdown['tax_amount']) }}</td></tr>
                        <tr><td>Order totals</td><td class="text-end">{{ $rupee($breakdown['grand_total']) }}</td></tr>
                        <tr><td>Items cancelled after payment</td><td class="text-end">{{ $rupee($breakdown['cancelled_items']) }}</td></tr>
                        <tr><td>Refunds processed</td><td class="text-end">&minus;{{ $rupee($breakdown['refunded']) }}</td></tr>
                        <tr class="fw-bold"><td>Net revenue</td><td class="text-end">{{ $rupee($breakdown['net']) }}</td></tr>
                    </tbody>
                </table>
            </div>
            <p class="ap-note">Orders are counted on the day they were placed. For the day the money moved, see money in and out. Orders refunded in full are not in this table. The tax line follows the shop's tax setting and may already be part of the item prices.</p>
        </div>
    </div>

    <x-admin.table-card title="Paid orders by day">
        <x-slot:head>
            <th>Date</th>
            <th class="text-end">Orders</th>
            <th class="text-end">Subtotal</th>
            <th class="text-end">Discount</th>
            <th class="text-end">Shipping</th>
            <th class="text-end">Tax</th>
            <th class="text-end">Order total</th>
            <th class="text-end">Collected</th>
            <th class="text-end">Refunded</th>
            <th class="text-end">Net revenue</th>
        </x-slot:head>

        @forelse ($daily as $row)
            <tr>
                <td>{{ \Illuminate\Support\Carbon::parse($row->day)->format('d M Y') }}</td>
                <td class="text-end">{{ number_format((int) $row->orders) }}</td>
                @foreach (['subtotal', 'discount', 'shipping', 'tax', 'order_total', 'collected', 'refunded', 'net'] as $part)<td class="text-end text-nowrap">{{ \App\Support\Money::show((int) $row->$part) }}</td>@endforeach
            </tr>
        @empty
            <tr>
                <td colspan="10">
                    <x-admin.empty-state>No paid sales in this period.</x-admin.empty-state>
                </td>
            </tr>
        @endforelse

        <x-slot:pagination>
            {{ $daily->links() }}
        </x-slot:pagination>
    </x-admin.table-card>

</main>
</x-admin-layout>
