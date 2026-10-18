{{--
    The shared price line: [53% OFF] [~~₹399~~] ₹189. $presentation comes from App\Services\Storefront\PricePresenter
    (forProduct for cards, forVariant on the product page) — this component only renders, it never calculates.
    size: card | pdp.
--}}
@props(['presentation' => null, 'size' => 'card'])
@if ($presentation)
    <div {{ $attributes->merge(['class' => 'price-line price-line--'.$size]) }}>
        @if ($presentation['percent'])
            <span class="price-line__off" data-price-off>{{ $presentation['percent'] }}% OFF</span>
        @endif
        @if ($presentation['compare'])
            <del class="price-line__compare" data-price-compare><span class="visually-hidden">Original price </span>₹{{ number_format($presentation['compare'], 2) }}</del>
        @endif
        <span class="price-line__now" data-price-now>
            @if ($presentation['from'])<span class="price-line__from">From</span>@endif
            <span class="visually-hidden">{{ $presentation['compare'] ? 'Now ' : '' }}</span>₹{{ number_format($presentation['price'], 2) }}
        </span>
    </div>
@else
    <div {{ $attributes->merge(['class' => 'price-line price-line--'.$size]) }}>
        <span class="price-line__now price-line__now--na">Price unavailable</span>
    </div>
@endif
