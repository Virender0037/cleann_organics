{{-- Subtotal / discount / shipping / total. Figures come from CheckoutService; nothing is calculated in the browser. --}}
@props(['subtotal', 'discount' => 0, 'coupon' => null, 'shipping' => 0, 'shippingLabel' => 'Shipping', 'total', 'tax' => 0])
<dl class="sf-totals">
    <div><dt>Subtotal:</dt><dd>₹{{ number_format($subtotal, 2) }}</dd></div>
    @if ($discount > 0)
        <div class="sf-totals__save"><dt>Discount{{ $coupon ? ' ('.$coupon.')' : '' }}:</dt><dd>&minus; ₹{{ number_format($discount, 2) }}</dd></div>
    @endif
    <div><dt>{{ $shippingLabel }}:</dt><dd>{{ $shipping > 0 ? '₹'.number_format($shipping, 2) : 'Free' }}</dd></div>
    <div class="sf-totals__grand"><dt>Total:</dt><dd>₹{{ number_format($total, 2) }}</dd></div>
</dl>
<p class="sf-totals__note">Inclusive of all taxes{{ $tax > 0 ? ' (includes GST ₹'.number_format($tax, 2).')' : '' }}.</p>
