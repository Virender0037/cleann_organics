@php
    $choices = [
        'order_status' => ['Order status', collect(\App\Models\Order::STATUSES)->mapWithKeys(fn ($status) => [$status => ucfirst($status)])->all()],
        'payment_status' => ['Payment status', ['pending' => 'Pending', 'paid' => 'Paid', 'failed' => 'Failed', 'partially_refunded' => 'Partly refunded', 'refunded' => 'Refunded']],
        'payment_method' => ['Payment method', ['cod' => 'Cash on Delivery', 'razorpay' => 'Razorpay', 'bank_transfer' => 'Bank Transfer', 'manual_upi' => 'Manual UPI (old)', 'upi' => 'UPI (old)']],
        'shipping_status' => ['Shipping status', ['none' => 'Not booked'] + collect(['creation_unconfirmed', 'failed', 'booked', 'pending_pickup', 'in_transit', 'out_for_delivery', 'exception', 'delivered', 'rto', 'cancelled'])->mapWithKeys(fn ($status) => [$status => \App\Models\Shipment::statusLabel($status)])->all()],
    ];
@endphp
<x-admin-layout title="Orders">
    <main id="ap-main" class="pc-container-edit">
        <x-admin.breadcrumb :items="[['label' => 'Sales'], ['label' => 'Orders']]" />
        <x-admin.page-header title="Orders" subtitle="Find an order, check its payment and send it on its way">
            <x-slot:actions>
                @adminroute('admin.sales.orders.export')<a href="{{ route('admin.sales.orders.export', request()->query()) }}" class="btn btn-light-secondary">
                    <i class="ph ph-download-simple me-1" aria-hidden="true"></i> Export CSV
                </a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>

        @include('admin.partials.alerts')

        <x-admin.table-card title="Order list">
            <x-slot:toolbar>
                <x-admin.filter-toolbar action="{{ route('admin.sales.orders.index') }}">
                    <div class="ap-filters__search">
                        <label for="f-search">Search</label>
                        <input type="search" id="f-search" name="search" class="form-control" value="{{ is_string(request('search')) ? request('search') : '' }}" placeholder="Order number, AWB, name or email">
                    </div>
                    @foreach ($choices as $field => [$label, $options])
                        <div>
                            <label for="f-{{ $field }}">{{ $label }}</label>
                            <select id="f-{{ $field }}" name="{{ $field }}" class="form-select">
                                <option value="">All</option>
                                @foreach ($options as $value => $text)
                                    <option value="{{ $value }}" @selected(request($field) === $value)>{{ $text }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    <div>
                        <label for="f-from">Placed from</label>
                        <input type="date" id="f-from" name="from" class="form-control" value="{{ is_string(request('from')) ? request('from') : '' }}">
                    </div>
                    <div>
                        <label for="f-to">Placed until</label>
                        <input type="date" id="f-to" name="to" class="form-control" value="{{ is_string(request('to')) ? request('to') : '' }}">
                    </div>
                </x-admin.filter-toolbar>
                <p class="ap-count">{{ number_format($orders->total()) }} {{ $orders->total() === 1 ? 'order' : 'orders' }}</p>
            </x-slot:toolbar>

            <x-slot:head>
                <th>Order</th>
                <th>Customer</th>
                <th>Total</th>
                <th>Payment</th>
                <th>Order status</th>
                <th>Shipping</th>
                <th><span class="visually-hidden">Actions</span></th>
            </x-slot:head>

            @forelse ($orders as $order)
                <tr>
                    <td>
                        @adminroute('admin.sales.orders.show')<a href="{{ route('admin.sales.orders.show', $order) }}">@endadminroute<strong>#{{ $order->order_number }}</strong>@adminroute('admin.sales.orders.show')</a>@endadminroute<br>
                        <small class="text-muted text-nowrap">{{ $order->created_at->inStoreTime()->format('d M Y, g:i A') }}</small>
                    </td>
                    <td>
                        {{ $order->user->name ?? '—' }}<br>
                        <small class="text-muted">{{ $order->user->email ?? '' }}</small>
                    </td>
                    <td class="text-nowrap">
                        ₹{{ number_format((float) $order->grand_total, 2) }}<br>
                        <small class="text-muted">{{ $order->items_count }} {{ $order->items_count === 1 ? 'item' : 'items' }}</small>
                    </td>
                    <td>
                        <x-admin.status-badge :status="$order->payment_status" /> <x-admin.test-payment-badge :payment="$order->payment" /><br>
                        <small class="text-muted text-nowrap">{{ $order->paymentMethodLabel() }}</small>
                    </td>
                    <td><x-admin.status-badge :status="$order->order_status" /></td>
                    <td>
                        @if ($shipment = $order->latestShipment)
                            {{ $shipment->adminStatusLabel() }}<br>
                            <small class="text-muted">{{ collect([$shipment->courier_name, $shipment->awb_number ? 'AWB '.$shipment->awb_number : null])->filter()->implode(' · ') }}</small>
                        @else
                            <span class="text-muted">Not booked</span>
                        @endif
                    </td>
                    <td class="text-nowrap text-end">
                        @adminroute('admin.sales.orders.show')<a href="{{ route('admin.sales.orders.show', $order) }}" class="btn btn-sm btn-info" title="View order" aria-label="View order {{ $order->order_number }}"><i class="ph ph-eye" aria-hidden="true"></i></a>@endadminroute
                        @adminroute('admin.sales.orders.print')<a href="{{ route('admin.sales.orders.print', [$order, 'auto' => 1]) }}" target="_blank" rel="noopener" class="btn btn-sm btn-success" title="Print Order" aria-label="Print order {{ $order->order_number }}"><i class="ph ph-printer" aria-hidden="true"></i></a>@endadminroute
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7"><x-admin.empty-state icon="ph ph-receipt">No orders found. Try fewer filters.</x-admin.empty-state></td>
                </tr>
            @endforelse

            <x-slot:pagination>{{ $orders->links() }}</x-slot:pagination>
        </x-admin.table-card>
    </main>
</x-admin-layout>
