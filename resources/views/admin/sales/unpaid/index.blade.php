<x-admin-layout title="Unpaid online orders">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Sales'], ['label' => 'Unpaid online orders']]" />
    <x-admin.page-header title="Unpaid online orders" :subtitle="$minutes ? 'Customers have '.$minutes.' minutes to pay. Then Razorpay is asked, and unpaid items go back in stock.' : 'The time limit is switched off: items stay reserved until you release them.'">
        <x-slot:actions>@adminroute('admin.settings.order-policies.index')<a class="btn btn-light-secondary" href="{{ route('admin.settings.order-policies.index') }}">Change the time</a>@endadminroute</x-slot:actions>
    </x-admin.page-header>
    @include('admin.partials.alerts')

    <ul class="nav nav-tabs mb-3">
        @foreach (\App\Http\Controllers\Admin\UnpaidOrderController::TABS as $key => $label)
            <li class="nav-item"><a @class(['nav-link', 'active' => $show === $key]) @if ($show === $key) aria-current="page" @endif href="{{ route('admin.sales.unpaid.index', ['show' => $key]) }}">{{ $label }} ({{ $counts[$key] }})</a></li>
        @endforeach
    </ul>

    @if ($stock)
        <x-admin.table-card title="Items held by unpaid online orders">
            <x-slot:head><th>Product</th><th>SKU</th><th>Reserved</th><th>Orders</th><th>Still for sale</th></x-slot:head>
            @forelse ($stock as $row)
                <tr><td>{{ $row->variant?->product?->name ?? 'Deleted product' }}</td><td>{{ $row->variant?->sku ?? '—' }}</td><td>{{ $row->units }}</td><td>{{ $row->orders }}</td><td>{{ $row->variant?->stock_quantity ?? '—' }}</td></tr>
            @empty
                <tr><td colspan="5"><x-admin.empty-state>No stock is reserved.</x-admin.empty-state></td></tr>
            @endforelse
            <x-slot:pagination>{{ $stock->links() }}</x-slot:pagination>
        </x-admin.table-card>
    @else
        <x-admin.table-card :title="\App\Http\Controllers\Admin\UnpaidOrderController::TABS[$show]">
            <x-slot:head><th>Order</th><th>Customer</th><th>Total</th><th>Units</th><th>{{ $show === 'expired' ? 'Result' : 'Pay by' }}</th><th>Payment</th><th><span class="visually-hidden">Actions</span></th></x-slot:head>
            @forelse ($orders as $order)
                <tr>
                    <td><strong>#{{ $order->order_number }}</strong>@if ($order->payment?->isTestMode()) <span class="badge bg-light text-dark">Test</span>@endif<br><small class="text-muted">{{ $order->created_at->inStoreTime()->format('d M Y, g:i A') }}</small></td>
                    <td>{{ $order->user?->name ?? '—' }}</td>
                    <td>₹{{ number_format((float) $order->grand_total, 2) }}</td>
                    <td>{{ (int) $order->units }}</td>
                    @if ($show === 'expired')
                        <td>{{ $order->isExpired() ? 'Closed, items back in stock' : ($order->order_status === 'cancelled' ? 'Cancelled later' : 'Paid late, order goes on') }}<br><small class="text-muted">{{ $order->expired_at->inStoreTime()->format('d M Y, g:i A') }}</small></td>
                    @else
                        <td>{{ $order->payment_expires_at?->inStoreTime()->format('d M Y, g:i A') ?? 'No time limit' }}@if ($order->isPaymentOverdue())<br><small class="text-danger">Time is over</small>@endif</td>
                    @endif
                    <td>{{ $order->payment_review ?? $order->customerPaymentLabel() }}@if ($order->payment_checked_at)<br><small class="text-muted">Checked {{ $order->payment_checked_at->inStoreTime()->format('d M, g:i A') }}</small>@endif</td>
                    <td class="text-end">
                        @adminroute('admin.sales.orders.show')<a class="btn btn-sm btn-light-secondary" href="{{ route('admin.sales.orders.show', $order) }}">Open<span class="visually-hidden"> order {{ $order->order_number }}</span></a>@endadminroute
                        @if ($show !== 'expired' && ($order->isPaymentOverdue() || ! $order->payment_expires_at))
                            @adminroute('admin.sales.unpaid.check')
                                <form method="POST" class="d-inline" action="{{ route('admin.sales.unpaid.check', $order) }}" data-confirm="Ask Razorpay about order #{{ $order->order_number }}? If nothing was paid, the order closes and its items go back in stock.">@csrf <button class="btn btn-sm btn-primary">Check and release<span class="visually-hidden"> order {{ $order->order_number }}</span></button></form>
                            @endadminroute
                        @endif
                        @if ($show === 'review' && $order->payment_review)
                            @adminroute('admin.sales.unpaid.release')
                                <form method="POST" class="mt-2" action="{{ route('admin.sales.unpaid.release', $order) }}" data-confirm="Close order #{{ $order->order_number }} although Razorpay gave no clear answer? Do this only after looking in the Razorpay Dashboard.">@csrf
                                    <input class="form-control form-control-sm mb-2" style="min-width:13rem" name="note" required minlength="5" maxlength="150" placeholder="What you checked" aria-label="What you checked for order {{ $order->order_number }}">
                                    <button class="btn btn-sm btn-outline-danger">Release by hand</button>
                                </form>
                            @endadminroute
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-admin.empty-state>{{ ['waiting' => 'No online order is waiting for payment.', 'review' => 'No payment needs a check.', 'expired' => 'No order has expired.'][$show] }}</x-admin.empty-state></td></tr>
            @endforelse
            <x-slot:pagination>{{ $orders->links() }}</x-slot:pagination>
        </x-admin.table-card>
    @endif
</main>
</x-admin-layout>
