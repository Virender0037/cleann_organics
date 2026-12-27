{{--
    One cart item, used by the cart page (editable) and the checkout review. $line comes from CartService::lines(); every
    price shown was calculated by the server. Every change is a normal form, so the cart works without JavaScript.
--}}
@props(['line', 'editable' => true])
@php
    $name = $line['product']->name ?? 'Product';
@endphp
<li class="sf-line" data-cart-line data-item-key="{{ $line['key'] }}">
    <a href="{{ $line['product_url'] ?? route('shop') }}" class="sf-line__img" tabindex="-1" aria-hidden="true">
        <img src="{{ $line['thumbnail_url'] ?? asset('images/placeholders/product.svg') }}" {{ image_sizes($line['thumbnail_path'] ?? null, '96px') }} alt="" width="96" height="96" style="max-width:120px;max-height:120px;" loading="lazy">
    </a>
    <div class="sf-line__text">
        <h3><a href="{{ $line['product_url'] ?? route('shop') }}">{{ $name }}</a></h3>
        @if ($line['available'])
            <p>{{ $line['variant_label'] }}</p>
            <p class="sf-line__unit">₹{{ number_format($line['unit_price'], 2) }} each{{ $editable ? '' : ' × '.$line['quantity'] }}</p>
        @else
            <p class="sf-line__gone">No longer available. Remove it to continue to checkout.</p>
        @endif
    </div>
    <p class="sf-line__total">₹{{ number_format($line['subtotal'], 2) }}</p>
    @if ($editable)
        <div class="sf-line__actions">
            @if ($line['available'])
                <form action="{{ route('cart.items.update', $line['key']) }}" method="POST" data-cart-form="update" data-keep-scroll>
                    @csrf
                    @method('PATCH')
                    <div class="counter-btn-wrapper sf-qty sf-qty--sm">
                        <button type="button" class="counter-btn-dec counter-btn" aria-label="Decrease quantity for {{ $name }}" @disabled($line['quantity'] <= 1)
                            onclick="var i=this.nextElementSibling; if (parseInt(i.value,10) > parseInt(i.min,10)) { i.stepDown(); i.form.requestSubmit(); }">−</button>
                        <input type="number" inputmode="numeric" name="quantity" class="counter-btn-counter" min="1" max="{{ $line['variant']->stock_quantity }}" value="{{ $line['quantity'] }}"
                            aria-label="Quantity for {{ $name }}" onchange="this.form.requestSubmit()">
                        <button type="button" class="counter-btn-inc counter-btn" aria-label="Increase quantity for {{ $name }}" @disabled($line['quantity'] >= $line['variant']->stock_quantity)
                            onclick="var i=this.previousElementSibling; if (parseInt(i.value,10) < parseInt(i.max,10)) { i.stepUp(); i.form.requestSubmit(); }">+</button>
                    </div>
                </form>
            @endif
            <form action="{{ route('cart.items.destroy', $line['key']) }}" method="POST" data-cart-form="remove" data-keep-scroll>
                @csrf
                @method('DELETE')
                <button type="submit" class="sf-textbtn" aria-label="Remove {{ $name }} from cart">Remove</button>
            </form>
        </div>
    @endif
</li>
