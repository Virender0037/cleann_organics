<x-layouts.app
    :meta-title="$metaTitle"
    :meta-description="$metaDescription"
    :canonical-url="$canonicalUrl"
    :og-image="$ogImage"
    :og-image-alt="$ogImageAlt"
    :og-type="$ogType"
>
    @include('products._structured-data')
    @php
        $galleryMedia = collect();
        if ($defaultVariant) {
            $sorted = $defaultVariant->images->sortBy('sort_order')->values();
            $primary = $sorted->firstWhere('is_primary', true);
            $galleryMedia = $primary
                ? collect([$primary])->concat($sorted->reject(fn ($i) => $i->id === $primary->id))
                : $sorted;
        }
        $headlineTier = $defaultVariant?->headlineTier();
        $tiersForPanel = $defaultVariant?->hasMultipleTiers() ? $defaultVariant->pricingTiers() : [];
        $placeholder = asset('images/placeholders/product.svg');
        $media = $galleryMedia->map(fn ($item) => [
            'srcset' => $item->media_type === 'video' ? '' : \App\Support\ImageSizes::srcset($item->image),
            'type' => $item->media_type,
            // Videos have no sensible image fallback, so only pictures are protected against a missing file.
            'url' => $item->media_type === 'video' ? \Illuminate\Support\Facades\Storage::url($item->image) : storage_image_url($item->image, $placeholder),
        ])->values();
        if ($media->isEmpty()) {
            $media = collect([['type' => 'image', 'url' => $placeholder]]);
        }
        $firstIsVideo = $media[0]['type'] === 'video';
        $purchasable = (bool) $defaultVariant?->isPurchasable();
        $shop = app(\App\Services\Storefront\StorefrontSettings::class);
        $threshold = $shop->formatMoney($shop->freeShippingThreshold());
    @endphp

    <div class="section breedcrumb">
        <div class="breedcrumb__img-wrapper">
            <div class="container">
                <ul class="breedcrumb__content">
                    <li><a href="{{ route('home') }}">Home<span>/</span></a></li>
                    <li><a href="{{ route('shop') }}">Shop<span>/</span></a></li>
                    @if ($product->category)
                        <li><a href="{{ route('category.show', $product->category->slug) }}">{{ $product->category->name }}<span>/</span></a></li>
                    @endif
                    <li class="active"><a href="{{ route('products.show', $product->slug) }}">{{ $product->name }}</a></li>
                </ul>
            </div>
        </div>
    </div>

    <x-frontend.breadcrumb-data :items="array_values(array_filter([['Shop', route('shop')], $product->category ? [$product->category->name, route('category.show', $product->category->slug)] : null, [$product->name, route('products.show', $product->slug)]]))" />
    <section class="products sf-pdp">
        <div class="container">
            <div class="sf-pdp__layout">
                <div class="sf-gallery {{ $media->count() < 2 ? 'sf-gallery--single' : '' }}">
                    <div class="sf-gallery__rail" id="gallery-thumbs" role="group" aria-label="Product pictures">
                        @foreach ($media as $index => $item)
                            <button type="button" class="gallery-item {{ $index === 0 ? 'active' : '' }}" data-type="{{ $item['type'] }}" data-url="{{ $item['url'] }}" data-srcset="{{ $item['srcset'] ?? '' }}" aria-label="Show {{ $item['type'] === 'video' ? 'video' : 'picture' }} {{ $index + 1 }}" aria-current="{{ $index === 0 ? 'true' : 'false' }}">
                                @if ($item['type'] === 'video')
                                    <video src="{{ $item['url'] }}" muted playsinline preload="metadata"></video>
                                @else
                                    <img src="{{ $item['url'] }}" @if (! empty($item['srcset'])) srcset="{{ $item['srcset'] }}" sizes="96px" @endif alt="" loading="lazy" />
                                @endif
                            </button>
                        @endforeach
                    </div>
                    <div class="sf-gallery__main {{ $firstIsVideo ? 'is-video' : '' }}" id="gallery-main-viewer">
                        <img class="product-main-image" id="main-viewer-image" src="{{ $firstIsVideo ? $placeholder : $media[0]['url'] }}" @if (! $firstIsVideo && ! empty($media[0]['srcset'])) srcset="{{ $media[0]['srcset'] }}" @endif sizes="(max-width: 991px) 92vw, 560px" alt="{{ $product->name }}" fetchpriority="high" @if ($firstIsVideo) hidden @endif />
                        <video id="main-viewer-video" controls playsinline @if ($firstIsVideo) src="{{ $media[0]['url'] }}" @else hidden @endif></video>
                        <button type="button" class="sf-gallery__nav sf-gallery__nav--prev" data-gallery-step="-1" aria-label="Previous picture"><x-frontend.icon name="chevron-left" /></button>
                        <button type="button" class="sf-gallery__nav sf-gallery__nav--next" data-gallery-step="1" aria-label="Next picture"><x-frontend.icon name="chevron-right" /></button>
                        <span class="sf-gallery__count" id="gallery-counter" aria-hidden="true">1 / {{ $media->count() }}</span>
                        <button type="button" class="sf-gallery__zoom" id="gallery-open" aria-label="Open full-screen view"><x-frontend.icon name="zoom" :size="20" /></button>
                    </div>
                    <dialog class="sf-lightbox" id="gallery-dialog" aria-label="Product pictures, full screen">
                        <button type="button" class="sf-lightbox__close" data-gallery-close aria-label="Close full-screen view"><x-frontend.icon name="close" :size="26" /></button>
                        <div class="sf-lightbox__stage"><img src="{{ $placeholder }}" alt="{{ $product->name }}" loading="lazy"></div>
                        <button type="button" class="sf-gallery__nav sf-gallery__nav--prev" data-gallery-step="-1" aria-label="Previous picture"><x-frontend.icon name="chevron-left" /></button>
                        <button type="button" class="sf-gallery__nav sf-gallery__nav--next" data-gallery-step="1" aria-label="Next picture"><x-frontend.icon name="chevron-right" /></button>
                    </dialog>
                </div>

                <div class="products__content sf-pdp__info">
                    <div class="sf-pdp__top">
                        @if ($product->category)
                            <a href="{{ route('category.show', $product->category->slug) }}" class="sf-pdp__cat">{{ $product->category->name }}</a>
                        @endif
                        <span class="products__content-stock {{ $purchasable ? 'stock-in' : 'stock-out' }}" id="stock-badge"><span id="stock-badge-label">{{ $defaultVariant?->stockLabel() ?? 'Unavailable' }}</span></span>
                    </div>
                    <h1 class="sf-page-title">{{ $product->name }}</h1>
                    <div class="sf-pdp__facts">
                        <x-frontend.rating-badge :rating="$ratingSummary" :unrated="$unratedText" class="rating-badge--pdp" />
                        @if ($reviewCount > 0)
                            <a href="#reviews">Read reviews</a>
                        @endif
                        <span>SKU: <span id="variant-sku">{{ $defaultVariant?->sku ?? '—' }}</span></span>
                        @if ($product->brand)<span>Brand: {{ $product->brand }}</span>@endif
                    </div>
                    @if ($product->short_description)
                        <p class="sf-pdp__short">{{ $product->short_description }}</p>
                    @endif

                    <div class="products__content-price products__content-price--panel {{ $defaultVariant?->hasMultipleTiers() ? 'has-tiers' : '' }}" id="price-block">
                            @if ($headlineTier)
                                <div class="products__content-price__main">
                                    {{-- "53% OFF  ~~₹399~~  ₹189": the MRP comparison (PricePresenter) for the base quantity. --}}
                                    @if ($pricing && $pricing['compare'])
                                        <div class="price-discount-row price-discount-row--mrp" id="price-discount-row">
                                            <span class="price-line__off">{{ $pricing['percent'] }}% OFF</span>
                                            <del class="font-body--xxl-400 price-original" id="price-compare"><span class="visually-hidden">Original price </span>₹{{ number_format($pricing['compare'], 2) }}</del>
                                        </div>
                                    @endif
                                    <h2 class="font-body--xxxl-500">
                                        <span id="price-current">₹{{ number_format($headlineTier['price'], 2) }}</span>
                                        @if ($defaultVariant?->hasMultipleTiers())
                                            <span class="font-body--md-400 price-each" id="price-each">each</span>
                                        @endif
                                    </h2>
                                </div>
                            @else
                                <div class="products__content-price__main">
                                    <h2 class="font-body--xxxl-500" id="price-current">Price unavailable</h2>
                                </div>
                            @endif
                        </div>

                        {{--
                            Always present in the DOM (even for a non-tiered default
                            variant) and just hidden via the same native `hidden`
                            attribute this file already uses for the gallery's
                            img/video toggle — switching TO a tiered variant later
                            needs this element to already exist so the JS can reveal
                            and populate it, rather than having to create it from
                            scratch.
                        --}}
                    <p class="sf-pdp__tax">Inclusive of all taxes</p>

                    @if ($variants->count() > 1)
                        <div class="sf-options">
                            <h2 id="variant-label">Choose an option</h2>
                            <div role="group" aria-labelledby="variant-label" id="variant-selector" class="sf-options__list">
                                @foreach ($variants as $variant)
                                    <button
                                        type="button"
                                        class="tag-btn variant-option {{ $variant->id === $defaultVariant?->id ? 'active' : '' }}"
                                        data-variant-id="{{ $variant->id }}"
                                        aria-pressed="{{ $variant->id === $defaultVariant?->id ? 'true' : 'false' }}"
                                        @unless ($variant->isPurchasable()) disabled aria-disabled="true" title="Out of stock" @endunless
                                    >{{ $variant->displayLabel() }}</button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="products__content-tier-panel" id="price-tiers-panel" @unless ($defaultVariant?->hasMultipleTiers()) hidden @endunless>
                            <div class="products__content-tier-panel__header">
                                <span class="products__content-tier-panel__header-icon">
                                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <rect x="1.5" y="9" width="3" height="5.5" rx="0.8" fill="currentColor" />
                                        <rect x="6.5" y="5.5" width="3" height="9" rx="0.8" fill="currentColor" />
                                        <rect x="11.5" y="2" width="3" height="12.5" rx="0.8" fill="currentColor" />
                                    </svg>
                                </span>
                                <h3 class="products__content-tier-panel__heading">Quantity-based Pricing</h3>
                            </div>
                            <ul class="products__content-tier-panel__list" id="price-tiers">
                                @foreach ($tiersForPanel as $index => $tier)
                                    <li class="products__content-tier-panel__row {{ $index === 0 ? 'is-active' : '' }}">
                                        <span class="products__content-tier-panel__qty">{{ $tier['quantity'] }}+ qty</span>
                                        <span class="products__content-tier-panel__price">₹{{ number_format($tier['price'], 2) }} <span class="products__content-tier-panel__unit">each</span></span>
                                        <span class="products__content-tier-panel__badges">
                                            @if ($index === 0)
                                                <span class="products__content-tier-panel__badge products__content-tier-panel__badge--active">Your current price</span>
                                            @endif
                                            @if ($index === count($tiersForPanel) - 1)
                                                <span class="products__content-tier-panel__badge products__content-tier-panel__badge--best">Best price</span>
                                            @endif
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        {{--
                            Populated entirely by the tier-pricing JS below (initial
                            render, +/-, manual quantity input, variant switch all go
                            through the same helper) — quantity-aware line total and
                            the next-tier/best-price incentive banner.
                        --}}
                    <div class="products__content-tier-feedback" id="tier-pricing-feedback"></div>

                    <div class="sf-buy">
                        <form action="{{ route('cart.items.store') }}" method="POST" id="add-to-cart-form" data-cart-form="add" class="sf-buy__form">
                            @csrf
                            <input type="hidden" name="product_variant_id" id="add-to-cart-variant-id" value="{{ $defaultVariant?->id }}" />
                            <div class="counter-btn-wrapper sf-qty">
                                <button type="button" class="counter-btn-dec counter-btn" onclick="decrement()" aria-label="Decrease quantity">−</button>
                                <input type="number" inputmode="numeric" name="quantity" id="counter-btn-counter" class="counter-btn-counter" min="1" max="{{ $defaultVariant?->stock_quantity ?? 1 }}" value="1" aria-label="Quantity" />
                                <button type="button" class="counter-btn-inc counter-btn" onclick="increment()" aria-label="Increase quantity">+</button>
                            </div>
                            <button type="submit" class="button button--lg button--outline" id="add-to-cart-btn" data-purchase @unless ($purchasable) disabled aria-disabled="true" @endunless><x-frontend.icon name="bag" :size="20" />Add to Cart</button>
                            {{-- Goes to the normal checkout; nothing is ordered until the customer confirms there. --}}
                            <button type="submit" class="button button--lg" name="buy_now" value="1" data-purchase @unless ($purchasable) disabled aria-disabled="true" @endunless>Buy Now</button>
                        </form>
                        <div class="sf-buy__more">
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
                                class="sf-buy__wish"
                            >
                                @csrf
                                @if ($isWishlisted)
                                    @method('DELETE')
                                @else
                                    <input type="hidden" name="product_id" value="{{ $product->id }}" />
                                @endif
                                <button
                                    type="submit"
                                    class="button-fav"
                                    aria-label="{{ $isWishlisted ? 'Remove from wishlist' : 'Add to wishlist' }}"
                                    aria-pressed="{{ $isWishlisted ? 'true' : 'false' }}"
                                >
                                    <x-frontend.icon name="heart" :size="22" />
                                </button>
                            </form>
                            <x-frontend.share-button
                                :url="route('products.show', $product->slug)"
                                :title="$product->name"
                                variant="pdp"
                                variant-input="#add-to-cart-variant-id"
                                :default-variant="$variants->first()?->id"
                            />
                        </div>
                    </div>

                    @if ($comparePayloads->isNotEmpty())
                            <section class="compare compare--pdp" id="compare-prices" aria-labelledby="compare-heading" @unless ($defaultCompare) hidden @endunless>
                                <div class="compare__title-row">
                                    <h2 class="compare__title" id="compare-heading">Compare prices</h2>
                                    <p class="compare__sub">See how our price stands against other marketplaces</p>
                                </div>
                                <div class="compare__body" data-compare-body>
                                    @if ($defaultCompare)
                                        <x-frontend.compare-offers :payload="$defaultCompare" mode="pdp" />
                                    @endif
                                </div>
                                @foreach ($comparePayloads as $compareVariantId => $comparePayload)
                                    <template data-compare-variant="{{ $compareVariantId }}">
                                        <x-frontend.compare-offers :payload="$comparePayload" mode="pdp" />
                                    </template>
                                @endforeach
                            </section>
                        @endif

                    @if ($deliveryCheckAvailable)
                        <div class="sf-pin">
                            <form id="pincode-form" action="{{ route('delivery-check') }}" method="GET">
                                <label for="pincode">Check delivery to your PIN code</label>
                                <div class="sf-pin__row">
                                    <input type="text" id="pincode" name="pincode" inputmode="numeric" autocomplete="postal-code" maxlength="6" placeholder="6-digit PIN code" aria-describedby="pincode-result">
                                    <button type="submit" class="button button--md button--outline">Check</button>
                                </div>
                            </form>
                            <p id="pincode-result" class="sf-pin__result" role="status"></p>
                        </div>
                    @endif

                    <ul class="sf-assure">
                        <li><x-frontend.icon name="truck" /><span><strong>Free shipping on orders of ₹{{ $threshold }} or more</strong><small>For smaller orders, the shipping charge is shown before you pay.</small></span></li>
                        <li><x-frontend.icon name="return" /><span><strong>{{ $product->is_returnable ? 'Returnable within '.$product->return_days.' '.\Illuminate\Support\Str::plural('day', $product->return_days).' of delivery' : 'This item is not eligible for returns' }}</strong><small><a href="{{ route('refund-return-policy') }}">Refund and return policy</a></small></span></li>
                    </ul>

                    @if ($product->tags->isNotEmpty())
                        <div class="sf-pdp__tags">
                            @foreach ($product->tags as $tag)
                                <a href="{{ route('shop', ['tag' => $tag->slug]) }}" class="tag-btn">{{ $tag->name }}</a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <div class="sf-details">
                <details class="sf-details__item" open>
                    <summary><h2>Description</h2><x-frontend.icon name="chevron-down" :size="20" /></summary>
                    <div class="sf-details__body">
                        @if ($product->description)
                            <p>{!! nl2br(e($product->description)) !!}</p>
                        @else
                            <p>No description provided yet.</p>
                        @endif
                    </div>
                </details>
                <details class="sf-details__item" open>
                    <summary><h2>Product details</h2><x-frontend.icon name="chevron-down" :size="20" /></summary>
                    <div class="sf-details__body">
                        <dl class="sf-specs">
                            @foreach ($product->specifications as $spec)
                                <div><dt>{{ $spec->title }}</dt><dd>{{ $spec->value }}</dd></div>
                            @endforeach
                            @if ($product->category)
                                <div><dt>Category</dt><dd>{{ $product->category->name }}</dd></div>
                            @endif
                            <div><dt>Availability</dt><dd id="tab-stock-status">{{ $defaultVariant?->stockLabel() ?? 'Unavailable' }}</dd></div>
                        </dl>
                    </div>
                </details>
            </div>
        </div>
    </section>

    <section class="sf-reviews section section--lg" id="reviews">
        <div class="container">
            <div class="sf-head"><h2 class="sf-head__title">Customer reviews</h2></div>
            <div class="sf-reviews__layout">
                <div>
                    @if ($reviewCount > 0 && $ratingSummary && $ratingSummary['average'] !== null)
                        <p class="sf-reviews__avg"><strong>{{ number_format($averageRating, 1) }}</strong> out of 5</p>
                        <p class="sf-reviews__total">{{ $reviewCount }} {{ \Illuminate\Support\Str::plural('review', $reviewCount) }}</p>
                        <ul class="sf-reviews__bars">
                            @foreach ([5, 4, 3, 2, 1] as $stars)
                                @php($starCount = $reviews->where('rating', $stars)->count())
                                <li><span>{{ $stars }} star</span><span class="sf-bar" aria-hidden="true"><span style="width: {{ round($starCount / $reviewCount * 100) }}%"></span></span><span>{{ $starCount }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="sf-reviews__write" id="write-review">
                        <h3>Write a Review</h3>
                        @auth
                            @if ($userReview)
                                @if ($userReview->status === 'pending')
                                    <p>Your review has been submitted and is awaiting moderation. It isn't public yet.</p>
                                @elseif ($userReview->status === 'rejected')
                                    <p>Your review was not approved for publication.</p>
                                @else
                                    <p>You've already reviewed this product. Thanks for your feedback!</p>
                                @endif
                            @elseif (! $canReview)
                                <p>Only customers who have received this product can review it. Once your order is delivered, you can write a review from your order details.</p>
                            @else
                                <form action="{{ route('reviews.store') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $product->id }}" />
                                    <div class="contact-form__content">
                                                        <div class="contact-form-input">
                                                            <label for="review-rating">Rating</label>
                                                            <select name="rating" id="review-rating" required>
                                                                <option value="">Select a rating</option>
                                                                @foreach (['Poor', 'Fair', 'Good', 'Very Good', 'Excellent'] as $index => $label)
                                                                    <option value="{{ $index + 1 }}" @selected((int) old('rating') === $index + 1)>{{ $index + 1 }} - {{ $label }}</option>
                                                                @endforeach
                                                            </select>
                                                            @error('rating')
                                                                <span style="color:#EA4B48;font-size:12px;">{{ $message }}</span>
                                                            @enderror
                                                        </div>

                                                        <div class="contact-form-input">
                                                            <label for="review-title">Title <span>(optional)</span></label>
                                                            <input type="text" id="review-title" name="title" value="{{ old('title') }}" placeholder="Sum up your review" maxlength="255" />
                                                            @error('title')
                                                                <span style="color:#EA4B48;font-size:12px;">{{ $message }}</span>
                                                            @enderror
                                                        </div>

                                                        <div class="contact-form-textarea" style="margin-bottom:16px;">
                                                            <label for="review-content" style="display:block;font-size:14px;line-height:21px;color:#1a1a1a;margin-bottom:6px;">Your review</label>
                                                            <textarea id="review-content" name="review" placeholder="What did you like or dislike?" required>{{ old('review') }}</textarea>
                                                            @error('review')
                                                                <span style="color:#EA4B48;font-size:12px;">{{ $message }}</span>
                                                            @enderror
                                                        </div>

                                                        <div class="contact-form-btn">
                                                            <button class="button button--md" type="submit">Submit Review</button>
                                                        </div>
                                                    </div>
                                </form>
                            @endif
                        @else
                            <p><a href="{{ route('sign-in') }}">Sign in</a> to write a review.</p>
                        @endauth
                    </div>
                </div>
                <div>
                    @forelse ($reviews as $review)
                        <article class="sf-review">
                            <header>
                                <h3>{{ $review->user->name ?? 'Verified Customer' }}</h3>
                                <x-frontend.rating-stars size="md" :rating="$review->rating" />
                                <time datetime="{{ $review->created_at->toDateString() }}">{{ $review->created_at->inStoreTime()->format('d M Y') }}</time>
                            </header>
                            @if ($review->title)<p class="sf-review__title">{{ $review->title }}</p>@endif
                            <p>{{ $review->review }}</p>
                        </article>
                    @empty
                        <p class="sf-reviews__none">No reviews yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </section>

    @foreach (\App\Models\ProductRelation::TYPES as $relationType => $relationTitle)
        <x-frontend.home-product-row :title="$relationTitle" section-class="section section--lg related" :products="$chosenProducts->get($relationType, collect())" source="chosen_products" />
    @endforeach
    <x-frontend.home-product-row title="Related Products" section-class="section section--lg related" :products="$relatedProducts" source="related_products" />

    <div class="sf-buybar" role="region" aria-label="Buy this product">
        <p><small>Price</small><strong id="buybar-price">{{ $headlineTier ? '₹'.number_format($headlineTier['price'], 2) : 'Unavailable' }}</strong></p>
        <button type="submit" form="add-to-cart-form" class="button button--md button--outline" data-purchase @unless ($purchasable) disabled aria-disabled="true" @endunless>Add to Cart</button>
        <button type="submit" form="add-to-cart-form" name="buy_now" value="1" class="button button--md" data-purchase @unless ($purchasable) disabled aria-disabled="true" @endunless>Buy Now</button>
    </div>

    <script type="application/json" id="product-data">{!! json_encode(['variants' => (object) $variantsPayload, 'defaultVariant' => $defaultVariant?->id, 'placeholder' => $placeholder], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
    <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ admin_asset('js/main.js') }}"></script>
    <script src="{{ admin_asset('js/cart.js') }}"></script>
    <script src="{{ admin_asset('js/compare-prices.js') }}"></script>
    <script src="{{ admin_asset('js/wishlist.js') }}"></script>
    <script src="{{ admin_asset('js/share.js') }}"></script>
    <script src="{{ admin_asset('js/product.js') }}"></script>
</x-layouts.app>
