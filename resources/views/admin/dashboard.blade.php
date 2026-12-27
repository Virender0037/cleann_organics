@php
    $money = fn ($value) => '₹'.number_format((float) $value, 2);
    $sum = fn (string $field) => array_sum(array_column($timeline, $field));
@endphp
<x-admin-layout title="Dashboard">
    <main id="ap-main" class="pc-container-edit admin-dashboard">

        <x-admin.page-header title="Dashboard" subtitle="{{ $period->label() }} · orders counted by the day they were placed">
            <x-slot:actions>
                @adminroute('admin.catalog.products.create')<a href="{{ route('admin.catalog.products.create') }}" class="btn btn-light-secondary"><i class="ph ph-plus me-1" aria-hidden="true"></i> Add product</a>@endadminroute
                @adminroute('admin.sales.orders.index')<a href="{{ route('admin.sales.orders.index') }}" class="btn btn-primary"><i class="ph ph-receipt me-1" aria-hidden="true"></i> View orders</a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>

        @admincan('dashboard.view')
        <div class="ap-period">
            <nav aria-label="Period">
                @foreach (\App\Services\Admin\DashboardPeriod::PRESETS as $key => $label)
                    @continue($key === 'custom')
                    <a href="{{ route('admin.dashboard', ['period' => $key]) }}" @class(['is-active' => $period->key === $key]) @if ($period->key === $key) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <form method="GET" action="{{ route('admin.dashboard') }}">
                <input type="hidden" name="period" value="custom">
                <label>From <input type="date" name="from" class="form-control" value="{{ $period->firstDay->format('Y-m-d') }}" required></label>
                <label>To <input type="date" name="to" class="form-control" value="{{ $period->lastDay->format('Y-m-d') }}" required></label>
                <button type="submit" @class(['btn', 'btn-primary' => $period->key === 'custom', 'btn-light-secondary' => $period->key !== 'custom'])>Apply</button>
            </form>
        </div>

        @if ($periodError)
            <div class="alert alert-warning" role="alert">{{ $periodError }} Showing the last 30 days instead.</div>
        @endif

        <div class="ap-kpis ap-kpis--lead">
            <x-admin.kpi money label="Net revenue" :value="$money($sales['net_revenue'])" :now="$sales['net_revenue']" :before="$salesBefore['net_revenue']" :href="route('admin.reports.sales.index')" />
            <x-admin.kpi label="Orders" :value="number_format($sales['orders'])" :now="$sales['orders']" :before="$salesBefore['orders']" :href="route('admin.sales.orders.index')" />
            <x-admin.kpi money label="Average paid order" :value="$money($sales['average_order'])" :now="$sales['average_order']" :before="$salesBefore['average_order']" />
            <x-admin.kpi label="Products sold" :value="number_format($unitsSold)" :now="$unitsSold" :before="$unitsBefore" :href="route('admin.reports.products.index')" />
        </div>

        <div class="ap-charts">
            @admincan('financial_reports.view')
            <x-admin.chart-columns class="ap-charts__wide" title="Net revenue" :total="$money($sales['net_revenue'])" :points="$timeline" field="revenue" money empty="No payments received for orders placed in this period." />
            @endadmincan
            <x-admin.chart-columns title="Orders placed" :total="number_format($sum('orders'))" :points="$timeline" field="orders" unit="order" empty="No orders in this period." />
            <x-admin.chart-columns title="New customers" :total="number_format($sum('customers'))" :points="$timeline" field="customers" unit="customer" empty="No new accounts in this period." />
        </div>

        <h2 class="ap-section-title">Money and customers</h2>
        <div class="ap-kpis">
            <x-admin.kpi money label="Total revenue" :value="$money($sales['total_revenue'])">Received, before refunds</x-admin.kpi>
            <x-admin.kpi money label="Refunds" :value="$money($sales['refunded_value'])" :href="route('admin.reports.refunds.index')">Processed. {{ $money($sales['refunds_waiting']) }} waiting</x-admin.kpi>
            <x-admin.kpi label="Paid orders" :value="number_format($sales['paid_orders'])" :href="route('admin.sales.orders.index', ['payment_status' => 'paid'])">Payment received</x-admin.kpi>
            <x-admin.kpi label="Awaiting payment" :value="number_format($sales['awaiting_payment'])" :href="route('admin.sales.orders.index', ['payment_status' => 'pending'])">@admincan('financial_reports.view') {{ $money($sales['awaiting_value']) }} @endadmincan online or by bank</x-admin.kpi>
            <x-admin.kpi label="Cash on Delivery orders" :value="number_format($sales['cod_orders'])" :href="route('admin.sales.orders.index', ['payment_method' => 'cod'])">@admincan('financial_reports.view') {{ $money($sales['cod_due']) }} still to collect, {{ $money($sales['cod_collected']) }} collected @endadmincan</x-admin.kpi>
            <x-admin.kpi label="New customers" :value="number_format($customers['new'])" :now="$customers['new']" :before="$customersBefore['new']" :href="route('admin.customers.index')" />
            <x-admin.kpi label="Returning customers" :value="number_format($customers['returning'])" :now="$customers['returning']" :before="$customersBefore['returning']" />
            <x-admin.kpi label="Cancelled orders" :value="number_format($sales['cancelled'])" :href="route('admin.sales.orders.index', ['order_status' => 'cancelled'])">{{ number_format($sales['cancelled_unpaid']) }} of them were never paid</x-admin.kpi>
            <x-admin.kpi label="Returns requested" :value="number_format($returnsRequested)" :href="route('admin.sales.returns.index')">Asked for in this period</x-admin.kpi>
        </div>

        <h2 class="ap-section-title">Waiting now</h2>
        <div class="ap-kpis">
            <x-admin.kpi label="Orders to confirm" :value="number_format($work['to_confirm'])" :href="route('admin.sales.orders.index', ['order_status' => 'pending'])">Status is pending</x-admin.kpi>
            <x-admin.kpi label="Orders to ship" :value="number_format($work['to_ship'])" :href="route('admin.sales.orders.index', ['order_status' => 'confirmed'])">Confirmed or packed</x-admin.kpi>
            <x-admin.kpi label="Shipments before pickup" :value="number_format($work['shipments_pending'])" :href="route('admin.sales.orders.index', ['shipping_status' => 'booked'])">Booked with a courier</x-admin.kpi>
            <x-admin.kpi label="Shipments in transit" :value="number_format($work['shipments_moving'])" :href="route('admin.sales.orders.index', ['shipping_status' => 'in_transit'])">With the courier</x-admin.kpi>
            <x-admin.kpi label="Delivered shipments" :value="number_format($work['shipments_delivered'])" :href="route('admin.sales.orders.index', ['shipping_status' => 'delivered'])">All time</x-admin.kpi>
            <x-admin.kpi label="Low stock variants" :value="number_format($work['low_stock'])" :tone="$work['low_stock'] ? 'warn' : null" :href="route('admin.inventory.low-stock.index')">At or below their alert level</x-admin.kpi>
            <x-admin.kpi label="Out of stock variants" :value="number_format($work['out_of_stock'])" :tone="$work['out_of_stock'] ? 'bad' : null" :href="route('admin.inventory.out-of-stock.index')">Cannot be ordered</x-admin.kpi>
        </div>

        <h2 class="ap-section-title">Breakdown for {{ $period->label() }}</h2>
        <div class="ap-charts ap-charts--three">
            <x-admin.chart-bars title="Top products by units ordered" :rows="$topProducts" empty="Nothing sold in this period." />
            @admincan('financial_reports.view')
            <x-admin.chart-bars title="Order value by category" :rows="$categories" empty="Nothing sold in this period." />
            @endadmincan
            <x-admin.chart-bars title="Orders by payment method" :rows="$paymentMethods" empty="No orders in this period." />
            <x-admin.chart-bars title="Orders by status" :rows="$orderStatuses" empty="No orders in this period." />
            <x-admin.chart-bars title="Shipments by status" :rows="$shipmentStatuses" empty="No courier shipments booked in this period." />

            @admincan('inventory.view')
            <section class="card ap-chart">
                <header class="ap-chart__head"><h2>Stock alerts</h2>@adminroute('admin.inventory.low-stock.index')<a href="{{ route('admin.inventory.low-stock.index') }}">@endadminroute View all @adminroute('admin.inventory.low-stock.index')</a>@endadminroute</header>
                @if ($stockAlerts->isEmpty())
                    <x-admin.empty-state icon="ph ph-check-circle">Every variant is above its alert level.</x-admin.empty-state>
                @else
                    <ul class="ap-stock">
                        @foreach ($stockAlerts as $variant)
                            <li>
                                @adminroute('admin.catalog.variants.edit')<a href="{{ route('admin.catalog.variants.edit', $variant) }}">@endadminroute{{ $variant->product->name }}<small>{{ $variant->sku }}</small>@adminroute('admin.catalog.variants.edit')</a>@endadminroute
                                @if ($variant->stock_quantity == 0 || $variant->stock_status === 'out_of_stock')
                                    <x-admin.status-badge status="out_of_stock" />
                                @else
                                    <x-admin.status-badge status="low_stock" :label="$variant->stock_quantity.' left'" />
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
            @endadmincan
        </div>

        @admincan('orders.view')
        <x-admin.table-card title="Recent orders">
            <x-slot:head>
                <th>Order</th>
                <th>Customer</th>
                <th>Total</th>
                <th>Payment</th>
                <th>Status</th>
                <th>Placed</th>
            </x-slot:head>

            @forelse ($recentOrders as $order)
                <tr>
                    <td>@adminroute('admin.sales.orders.show')<a href="{{ route('admin.sales.orders.show', $order) }}">@endadminroute<strong>#{{ $order->order_number }}</strong>@adminroute('admin.sales.orders.show')</a>@endadminroute</td>
                    <td>{{ $order->user->name ?? '—' }}<br><small class="text-muted">{{ $order->user->email ?? '' }}</small></td>
                    <td>{{ $money($order->grand_total) }}</td>
                    <td><x-admin.status-badge :status="$order->payment_status" /> <x-admin.test-payment-badge :payment="$order->payment" /></td>
                    <td><x-admin.status-badge :status="$order->order_status" /></td>
                    <td>{{ $order->created_at->inStoreTime()->format('d M Y, g:i A') }}</td>
                </tr>
            @empty
                <tr><td colspan="6"><x-admin.empty-state icon="ph ph-receipt">No orders yet. New orders appear here as soon as customers place them.</x-admin.empty-state></td></tr>
            @endforelse
        </x-admin.table-card>
        @endadmincan

        <details class="ap-definitions">
            <summary>How these figures are calculated</summary>
            <dl>
                <dt>Net revenue</dt><dd>Money received for the orders placed in this period, including shipping and GST, minus the refunds that were processed. A refund that is waiting or failed takes nothing off.</dd>
                <dt>Total revenue</dt><dd>The same money before refunds. A second payment for an order that was already paid is not in it; it has to go back to the customer.</dd>
                <dt>Cash on Delivery</dt><dd>Counts as revenue once you record the cash on the order's payment page.</dd>
                <dt>Average paid order</dt><dd>Net revenue divided by the number of paid orders.</dd>
                <dt>Products sold, top products, categories</dt><dd>Items in orders that were not cancelled, paid or not. Category and product amounts are before coupons and shipping.</dd>
                <dt>Returning customers</dt><dd>Customers who placed an order in the period and had ordered before it.</dd>
                <dt>Previous period</dt><dd>The same number of days just before the selected dates.</dd>
                <dt>Days</dt><dd>Days follow the shop's time ({{ \App\Support\StoreTime::zone() }}).</dd>
                <dt>Razorpay Test Mode</dt><dd>Never counted. {{ $testOrders === 1 ? '1 test order was' : $testOrders.' test orders were' }} left out of this period.</dd>
            </dl>
        </details>
        @else
        <section class="card"><x-admin.empty-state icon="ph ph-hand-waving">You are signed in as {{ auth()->user()->name }} ({{ auth()->user()->adminRoleName() }}). Use the menu to open the areas your role covers.</x-admin.empty-state></section>
        @endadmincan
    </main>
</x-admin-layout>
