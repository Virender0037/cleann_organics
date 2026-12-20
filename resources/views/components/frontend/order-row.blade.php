{{-- One order in "Recent orders" and "Order history". --}}
@props(['order'])
<li>
    <a href="{{ route('orders.show', $order) }}" class="sf-order">
        <span class="sf-order__id"><strong>#{{ $order->order_number }}</strong><small>{{ $order->created_at->inStoreTime()->format('d M Y') }}</small></span>
        <span class="sf-order__pay">{{ $order->paymentMethodLabel() }}<small>{{ $order->customerPaymentLabel() }}</small></span>
        <x-frontend.order-status :status="$order->order_status" />
        <span class="sf-order__total">₹{{ number_format($order->grand_total, 2) }}</span>
        <span class="sf-order__go"><span class="visually-hidden">View Details</span><x-frontend.icon name="chevron-right" :size="20" /></span>
    </a>
</li>
