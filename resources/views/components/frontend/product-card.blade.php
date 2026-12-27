{{--
    The one product card used on every list: home, shop, category, search, wishlist and related products.
    `share` and `compare` are opt-in per list; `wrap` only adds an outer element when a list needs one.
--}}
@props(['product', 'wrapperClass' => '', 'wrap' => false, 'cardClass' => '', 'source' => 'product_card', 'share' => true, 'headingLevel' => 3])
@php
    // variants is expected pre-loaded, scoped to active and ordered
    // is_default desc, sort_order asc — first() is the variant a shopper
    // would see initially, same rule the product detail page uses.
    $variant = $product->variants->first();
    // Price, MRP, % OFF and rating all come from one presenter (shared with the product page and Sale Products):
    // the cheapest active variant's price — the same price the Shop's filter and sort use — "From" when there is
    // more than one, and an approved-reviews-only rating that respects the admin's display switches.
    $presenter = app(\App\Services\Storefront\PricePresenter::class);
    $pricing = $presenter->forProduct($product);
    $ratingSummary = $presenter->rating($product);
    // Stock: the card's cart button adds the default variant only; when it is sold out but another size is not, the
    // button leads to the product page to choose one instead of looking unavailable.
    $canAddDefault = $variant && $variant->isPurchasable();
    $otherOptionInStock = ! $canAddDefault && $product->variants->contains(fn ($v) => $v->isPurchasable());
    $soldOut = ! $canAddDefault && ! $otherOptionInStock;
    $thumbnail = $product->thumbnailImage();
    $badge = $product->is_best_seller
        ? 'Best Seller'
        : ($product->is_latest ? 'New' : null);
    $optionCount = $product->variants->count();
    $productUrl = route('products.show', $product->slug);
    // WishlistService is bound as a singleton (see AppServiceProvider) and
    // memoizes the current user's wishlisted product ids for the whole
    // request, so this is safe to call once per card without N+1 — the
    // underlying query runs at most once no matter how many cards render.
    $isWishlisted = app(\App\Services\Storefront\WishlistService::class)->isWishlisted($product->id);
    // Marketplace comparison: only when this list eager-loaded `visibleMarketplacePrices` (never lazy-loads per card)
    // and the card's variant actually has an offer. Otherwise the card is exactly as it always was.
    $comparePayload = $variant ? app(\App\Services\Storefront\MarketplaceComparison::class)->payload($product, $variant, $source) : null;
@endphp
@if ($wrap)
<div class="{{ $wrapperClass }}">
@endif
<article class="pcard {{ $cardClass }} {{ $soldOut ? 'pcard--soldout' : '' }}">
    <div class="pcard__media">
        <a href="{{ $productUrl }}" class="pcard__img" tabindex="-1" aria-hidden="true">
            <img src="{{ storage_image_url($thumbnail?->image, asset('images/placeholders/product.svg')) }}" {{ image_sizes($thumbnail?->image, '(max-width: 575px) 46vw, (max-width: 991px) 31vw, 300px') }} alt="{{ $product->name }}" width="400" height="400" loading="lazy" decoding="async" />
        </a>
        <div class="pcard__tags">
            @if ($soldOut)
                <span class="pcard__tag pcard__tag--muted">Out of stock</span>
            @else
                @if ($pricing && $pricing['percent'])
                    <span class="pcard__tag pcard__tag--sale" aria-hidden="true">-{{ $pricing['percent'] }}%</span>
                @endif
                @if ($badge)
                    <span class="pcard__tag">{{ $badge }}</span>
                @endif
            @endif
        </div>
        <div class="pcard__tools">
            <form
                action="{{ $isWishlisted ? route('wishlist.destroy', $product) : route('wishlist.store') }}"
                method="POST"
                data-wishlist-form
                data-wishlist-toggle
                data-product-id="{{ $product->id }}"
                data-store-url="{{ route('wishlist.store') }}"
                data-destroy-url="{{ route('wishlist.destroy', $product) }}"
                data-wishlisted="{{ $isWishlisted ? 'true' : 'false' }}"
                @guest data-login-url="{{ route('sign-in') }}" @endguest
            >
                @csrf
                @if ($isWishlisted)
                    @method('DELETE')
                @else
                    <input type="hidden" name="product_id" value="{{ $product->id }}" />
                @endif
                <button type="submit" class="action-btn" aria-label="{{ $isWishlisted ? 'Remove '.$product->name.' from wishlist' : 'Add '.$product->name.' to wishlist' }}" aria-pressed="{{ $isWishlisted ? 'true' : 'false' }}">
                    <x-frontend.icon name="heart" :size="20" />
                </button>
            </form>
            @if ($share)
                <x-frontend.share-button :url="$productUrl" :title="$product->name" variant="card" />
            @endif
        </div>
    </div>
    <div class="pcard__body">
        @if ($product->relationLoaded('category') && $product->category)
            <p class="pcard__cat">{{ $product->category->name }}</p>
        @endif
        <h{{ $headingLevel }} class="pcard__name"><a href="{{ $productUrl }}">{{ $product->name }}</a></h{{ $headingLevel }}>
        <div class="pcard__facts">
            <x-frontend.rating-badge :rating="$ratingSummary" class="pcard__rating" />
            @if ($optionCount > 1)
                <span class="pcard__options">{{ $optionCount }} options</span>
            @endif
            @if ($comparePayload)
                <button type="button" class="pcard__compare" data-compare-open data-product-name="{{ $product->name }}" aria-haspopup="dialog">
                    Compare prices ({{ count($comparePayload['offers']) }})
                </button>
                <template data-compare-template>
                    <x-frontend.compare-offers :payload="$comparePayload" mode="dialog" />
                </template>
                @once
                    <script src="{{ admin_asset('js/compare-prices.js') }}" defer></script>
                @endonce
            @endif
        </div>
        <div class="pcard__foot">
            <x-frontend.price :presentation="$pricing" class="pcard__price" />
            @if ($canAddDefault)
                <form action="{{ route('cart.items.store') }}" method="POST" data-cart-form="add">
                    @csrf
                    <input type="hidden" name="product_variant_id" value="{{ $variant->id }}" />
                    <input type="hidden" name="quantity" value="1" />
                    <button type="submit" class="pcard__add" aria-label="Add to cart: {{ $product->name }}"><x-frontend.icon name="bag" :size="18" />Add to cart</button>
                </form>
            @elseif ($otherOptionInStock)
                <a class="pcard__add" href="{{ $productUrl }}" aria-label="Choose option for {{ $product->name }}">Choose option</a>
            @else
                <a class="pcard__add pcard__add--off" href="{{ $productUrl }}" aria-label="View details of {{ $product->name }}, out of stock">View details</a>
            @endif
        </div>
    </div>
</article>
@if ($wrap)
</div>
@endif
