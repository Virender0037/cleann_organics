<x-layouts.app meta-title="Shopping Cart" :noindex="true">
    <x-frontend.breadcrumb :items="[['Shopping cart', route('shopping-cart')]]" />

    {{-- .shoping-cart is how cart.js recognises this page. --}}
    <section class="shoping-cart sf-page">
        <div class="container">
            <h1 class="sf-page-title">Shopping cart</h1>
            @if ($lines->isEmpty())
                <div class="sf-empty">
                    <x-frontend.icon name="bag" :size="40" />
                    <p>Your cart is empty.</p>
                    <a href="{{ route('shop') }}" class="button button--md">Continue Shopping</a>
                </div>
            @else
                <div class="sf-checkout">
                    <div>
                        <x-frontend.offer-bar :offers="$offers" :eligible="$eligibleAmount" />
                        <ul class="sf-lines" aria-label="Items in your cart">
                            @foreach ($lines as $line)
                                <x-frontend.cart-line :line="$line" />
                            @endforeach
                        </ul>
                        <div class="sf-lines__foot">
                            <a href="{{ route('shop') }}" class="sf-link"><x-frontend.icon name="chevron-left" :size="18" />Continue Shopping</a>
                            <form action="{{ route('cart.clear') }}" method="POST" data-cart-form="clear" data-confirm="Remove every item from your cart?" data-confirm-button="Clear cart">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="sf-textbtn">Clear Cart</button>
                            </form>
                        </div>
                    </div>
                    <aside class="sf-summary" aria-labelledby="summary-title">
                        <h2 id="summary-title">Order Summary</h2>
                        <x-frontend.coupon-form :coupon="$appliedCoupon" :discount="$discountAmount" />
                        <x-frontend.order-totals :subtotal="$subtotal" :discount="$discountAmount" :coupon="$appliedCoupon?->code" :shipping="$shippingEstimate" :total="$subtotal - $discountAmount + $shippingEstimate" :tax="$taxIncluded" />
                        <p class="sf-totals__note">Final shipping is confirmed at checkout, once you choose an address.</p>
                        @if ($lines->contains(fn ($line) => ! $line['available']))
                            <p class="sf-inline-error">Remove the unavailable item to continue.</p>
                            <button type="button" class="button button--lg w-100" disabled>Proceed to Checkout</button>
                        @else
                            <a href="{{ route('checkout') }}" class="button button--lg w-100">Proceed to Checkout</a>
                        @endif
                    </aside>
                </div>
            @endif
        </div>
    </section>

    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
    <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ admin_asset('js/main.js') }}"></script>
    <script src="{{ admin_asset('js/cart.js') }}"></script>
</x-layouts.app>
