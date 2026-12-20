{{-- The same coupon is shared by the cart and the checkout (CheckoutService::appliedCoupon). --}}
@props(['coupon' => null, 'discount' => 0])
<div class="sf-coupon {{ $coupon ? 'sf-coupon--applied' : '' }}">
    @if ($coupon)
        <p><x-frontend.icon name="tag" :size="18" /><span>Applied: <strong>{{ $coupon->code }}</strong>, you save ₹{{ number_format($discount, 2) }}</span></p>
        <form action="{{ route('checkout.coupon.remove') }}" method="POST" data-keep-scroll>
            @csrf
            @method('DELETE')
            <button type="submit" class="sf-textbtn" aria-label="Remove coupon {{ $coupon->code }}">Remove</button>
        </form>
    @else
        <form action="{{ route('checkout.coupon.apply') }}" method="POST" class="sf-coupon__form" data-keep-scroll>
            @csrf
            <label for="coupon-code">Coupon code</label>
            <div>
                <input type="text" id="coupon-code" name="code" autocomplete="off" autocapitalize="characters" required>
                <button class="button button--md button--outline" type="submit">Apply</button>
            </div>
        </form>
    @endif
</div>
