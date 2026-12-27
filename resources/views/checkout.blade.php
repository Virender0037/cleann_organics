<x-layouts.app meta-title="Checkout" :noindex="true">
    <x-frontend.breadcrumb :items="[['Shopping cart', route('shopping-cart')], ['Checkout', route('checkout')]]" />
    @php
        $total = $grandTotal ?? ($subtotal - $discountAmount + $shippingAmount);
        $methods = array_filter([
            'razorpay' => ($onlinePaymentReady ?? true) ? ['Pay Online', 'UPI (GPay, PhonePe, Paytm and other UPI apps), cards, net banking or wallets, secured by Razorpay.'] : null,
            'cod' => ['Cash on Delivery', 'Pay in cash when your order arrives.'],
            'bank_transfer' => ['Bank Transfer', 'Our bank details are shown on your order page after you place the order. We confirm the order once the payment is received.'],
        ]);
        $chosen = array_key_exists((string) old('payment_method'), $methods) ? old('payment_method') : array_key_first($methods);
        $addressErrors = $errors->hasAny(['name', 'phone', 'address_line_1', 'address_line_2', 'city', 'state', 'pincode', 'country', 'type']);
    @endphp

    <section class="sf-page">
        <div class="container">
            <h1 class="sf-page-title">Checkout</h1>
            @if ($lines->isEmpty())
                <div class="sf-empty">
                    <x-frontend.icon name="bag" :size="40" />
                    <p>Your cart is empty.</p>
                    <a href="{{ route('shop') }}" class="button button--md">Continue Shopping</a>
                </div>
            @elseif ($hasUnavailableLines)
                <div class="sf-empty">
                    <p>Some items in your cart are no longer available. Please review your cart before checking out.</p>
                    <a href="{{ route('shopping-cart') }}" class="button button--md">Review Cart</a>
                </div>
            @else
                <div class="sf-checkout">
                    <div class="sf-steps">
                        @if ($errors->any())
                            <div class="alert alert-danger" role="alert">
                                @foreach ($errors->all() as $error)
                                    <p>{{ $error }}</p>
                                @endforeach
                            </div>
                        @endif

                        <section class="sf-step" aria-labelledby="step-address">
                            <h2 id="step-address"><span aria-hidden="true">1</span>Delivery Address</h2>
                            @if ($addresses->isNotEmpty())
                                <form method="GET" action="{{ route('checkout') }}" data-keep-scroll>
                                    <fieldset>
                                        <legend class="visually-hidden">Deliver to</legend>
                                        @foreach ($addresses as $address)
                                            <label class="sf-choice">
                                                <input type="radio" name="address_id" value="{{ $address->id }}" onchange="this.form.requestSubmit()" @checked($selectedAddress?->id === $address->id)>
                                                <span>
                                                    <strong>{{ $address->name }}</strong>
                                                    <small class="sf-choice__tag">{{ ucfirst($address->type) }}{{ $address->is_default ? ' · Default' : '' }}</small>
                                                    <span>{{ $address->address_line_1 }}@if ($address->address_line_2), {{ $address->address_line_2 }}@endif, {{ $address->city }}, {{ $address->state }} {{ $address->pincode }}, {{ $address->country }}</span>
                                                    <span>{{ $address->phone }}</span>
                                                </span>
                                            </label>
                                        @endforeach
                                    </fieldset>
                                </form>
                            @endif
                            <details class="sf-add" @if ($addresses->isEmpty() || $addressErrors) open @endif>
                                <summary>Add a new address</summary>
                                <form action="{{ route('addresses.store') }}" method="POST">
                                    @csrf
                                    @include('partials.address-fields', ['address' => null, 'prefix' => 'checkout-new'])
                                    <button class="button button--md" type="submit">Save Address</button>
                                </form>
                            </details>
                        </section>

                        <section class="sf-step" aria-labelledby="step-payment">
                            <h2 id="step-payment"><span aria-hidden="true">2</span>Payment Method</h2>
                            <form id="place-order-form" action="{{ route('checkout.store') }}" method="POST">
                                @csrf
                                <input type="hidden" name="address_id" value="{{ $selectedAddress?->id }}" />
                                <fieldset>
                                    <legend class="visually-hidden">Pay by</legend>
                                    @foreach ($methods as $value => [$title, $help])
                                        <label class="sf-choice">
                                            <input type="radio" name="payment_method" value="{{ $value }}" @checked($chosen === $value)>
                                            <span><strong>{{ $title }}</strong><span>{{ $help }}</span></span>
                                        </label>
                                    @endforeach
                                </fieldset>
                            </form>
                        </section>

                        <section class="sf-step" aria-labelledby="step-review">
                            <h2 id="step-review"><span aria-hidden="true">3</span>Review Items</h2>
                            <ul class="sf-lines sf-lines--review">
                                @foreach ($lines as $line)
                                    <x-frontend.cart-line :line="$line" :editable="false" />
                                @endforeach
                            </ul>
                            <a href="{{ route('shopping-cart') }}" class="sf-link">Edit cart</a>
                        </section>
                    </div>

                    <aside class="sf-summary" aria-labelledby="summary-title">
                        <h2 id="summary-title">Order Summary</h2>
                        <x-frontend.coupon-form :coupon="$appliedCoupon" :discount="$discountAmount" />
                        <x-frontend.order-totals :subtotal="$subtotal" :discount="$discountAmount" :coupon="$appliedCoupon?->code" :shipping="$shippingAmount" :shipping-label="$selectedAddress ? 'Shipping' : 'Estimated shipping'" :total="$total" :tax="$taxAmount" />
                        <div class="sf-placebar">
                            <p><small>Total</small><strong>₹{{ number_format($total, 2) }}</strong></p>
                            <button class="button button--lg" type="submit" form="place-order-form" @unless ($selectedAddress) disabled aria-describedby="need-address" @endunless>Place Order</button>
                        </div>
                        @unless ($selectedAddress)
                            <p class="sf-inline-error" id="need-address">Add a delivery address to continue.</p>
                        @endunless
                        <x-frontend.offer-bar :offers="$offers" :eligible="$eligibleAmount" compact />
                    </aside>
                </div>
            @endif
        </div>
    </section>

    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
    <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ admin_asset('js/main.js') }}"></script>
    <script>
        // Place Order submits once: the button is disabled the moment the form is sent, so a double-click can't
        // fire a second request (the server also serialises Place Order per customer).
        (function () {
            var form = document.getElementById('place-order-form');
            if (! form) { return; }
            form.addEventListener('submit', function (event) {
                if (form.dataset.submitting === '1') { event.preventDefault(); return; }
                form.dataset.submitting = '1';
                document.querySelectorAll('button[form="place-order-form"]').forEach(function (button) {
                    button.disabled = true;
                    button.textContent = 'Placing order…';
                });
            });
            // Coming back via the browser's Back button restores the page from cache: re-enable it.
            window.addEventListener('pageshow', function (event) {
                if (event.persisted) { window.location.reload(); }
            });
        })();
    </script>
</x-layouts.app>
