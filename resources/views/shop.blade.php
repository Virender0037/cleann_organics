<x-layouts.app
    :meta-title="$metaTitle ?? null"
    :meta-description="$metaDescription ?? null"
    :canonical-url="$products->currentPage() > 1 ? ($canonicalUrl ?? url()->current()).'?page='.$products->currentPage() : ($canonicalUrl ?? null)"
    :noindex="request()->filled('search')"
>
@php
    $shopUrl = $activeCategory ? route('category.show', $activeCategory->slug) : route('shop');
    $searchTerm = is_string(request('search')) ? trim(request('search')) : '';
    $tagSlug = is_string(request('tag')) ? request('tag') : '';
    $rating = is_string(request('rating')) && ctype_digit(request('rating')) ? (int) request('rating') : null;
    $sort = is_string(request('sort')) ? request('sort') : 'newest';
    $hasPrice = $priceFilter['min'] !== null || $priceFilter['max'] !== null;
    // Every link and form on this page carries the other choices along, so filters combine instead of replacing each other.
    $kept = collect(request()->only(['search', 'category', 'tag', 'sort', 'rating', 'min_price', 'max_price', 'in_stock']))
        ->filter(fn ($value) => is_string($value) && $value !== '')->all();
    $link = function (array $set = [], array $drop = [], ?string $base = null) use ($kept, $shopUrl) {
        $query = array_diff_key(array_merge($kept, $set), array_flip($drop));

        return ($base ?? $shopUrl).($query ? '?'.http_build_query($query) : '');
    };
    // Sidebar filters currently applied (search and sort are not "filters": they survive "Clear all").
    $activeTag = $tags->firstWhere('slug', $tagSlug);
    $chips = collect([
        $activeCategory ? [$activeCategory->name, $link([], ['category'], route('shop'))] : null,
        $tagSlug !== '' ? [$activeTag?->name ?? $tagSlug, $link([], ['tag'])] : null,
        $hasPrice ? [
            $priceFilter['min'] === null ? 'Up to ₹'.number_format($priceFilter['max']) : ($priceFilter['max'] === null ? '₹'.number_format($priceFilter['min']).' and above' : '₹'.number_format($priceFilter['min']).' – ₹'.number_format($priceFilter['max'])),
            $link([], ['min_price', 'max_price']),
        ] : null,
        $rating ? [$rating.' stars'.($rating < 5 ? ' & up' : ''), $link([], ['rating'])] : null,
        $inStockOnly ? ['In stock', $link([], ['in_stock'])] : null,
    ])->filter()->values();
    $activeFilterCount = $chips->count();
    $clearFiltersUrl = $link([], ['category', 'tag', 'rating', 'min_price', 'max_price', 'in_stock'], route('shop'));
    // Whole-rupee slider bounds, rounded outwards so the cheapest and dearest products stay inside the range.
    $sliderMin = (int) floor($priceBounds['min']);
    $sliderMax = max($sliderMin + 1, (int) ceil($priceBounds['max']));
    $sliderStartMin = min($sliderMax, max($sliderMin, (int) floor($priceFilter['min'] ?? $sliderMin)));
    $sliderStartMax = max($sliderStartMin, min($sliderMax, (int) ceil($priceFilter['max'] ?? $sliderMax)));
@endphp
    <x-frontend.breadcrumb-data :items="$activeCategory ? [['Shop', route('shop')], [$activeCategory->name, route('category.show', $activeCategory->slug)]] : [['Shop', route('shop')]]" />
    <div class="section breedcrumb">
        <div class="breedcrumb__img-wrapper">
            <div class="container">
                <ul class="breedcrumb__content">
                    <li><a href="{{ route('home') }}">Home<span>/</span></a></li>
                    @if ($activeCategory)
                        <li><a href="{{ route('shop') }}">Shop<span>/</span></a></li>
                        <li class="active"><a href="{{ route('category.show', $activeCategory->slug) }}">{{ $activeCategory->name }}</a></li>
                    @else
                        <li class="active"><a href="{{ route('shop') }}">Shop</a></li>
                    @endif
                </ul>
            </div>
        </div>
    </div>

    <section class="shop shop--one sf-shop">
        <div class="container">
            <div class="sf-shop__intro">
                <h1 class="sf-page-title">{{ $searchTerm !== '' ? 'Results for “'.$searchTerm.'”' : ($activeCategory?->name ?? 'All products') }}</h1>
                @if ($activeCategory && filled($activeCategory->description) && $searchTerm === '')
                    <p>{{ \Illuminate\Support\Str::limit(trim(strip_tags($activeCategory->description)), 260) }}</p>
                @endif
            </div>

            <div class="sf-shop__layout">
                <aside class="shop__sidebar sf-filters" id="shop-filters" aria-label="Product filters">
                    <div class="shop__sidebar-head sf-filters__head d-lg-none">
                        <h2>Filters</h2>
                        <button type="button" class="shop__sidebar-close sf-icon-btn" data-panel-close aria-label="Close filters"><x-frontend.icon name="close" /></button>
                    </div>
                    <div class="shop__sidebar-content sf-filters__body">
                        @if ($activeFilterCount > 0)
                            <a href="{{ $clearFiltersUrl }}" class="sf-filters__clear">Clear all filters ({{ $activeFilterCount }})</a>
                        @endif

                        <details class="sf-filter" open>
                            <summary>Category<x-frontend.icon name="chevron-down" :size="18" /></summary>
                            <ul class="sf-filter__list">
                                <li><a href="{{ $link([], ['category'], route('shop')) }}" @if (! $activeCategory) aria-current="true" @endif>All categories</a></li>
                                @foreach ($categories as $category)
                                    @continue(empty($categoryCounts[$category->id]) && $activeCategory?->id !== $category->id)
                                    <li><a href="{{ $link([], ['category'], route('category.show', $category->slug)) }}" @if ($activeCategory?->id === $category->id) aria-current="true" @endif>{{ $category->name }}<span>({{ $categoryCounts[$category->id] ?? 0 }})</span></a></li>
                                @endforeach
                            </ul>
                        </details>

                        <details class="sf-filter" open>
                            <summary>Price<x-frontend.icon name="chevron-down" :size="18" /></summary>
                            <form id="price-filter-form" method="GET" action="{{ $shopUrl }}" class="price-filter">
                                @foreach ($kept as $name => $value)
                                    @continue(in_array($name, ['min_price', 'max_price'], true))
                                    <input type="hidden" name="{{ $name }}" value="{{ $value }}" />
                                @endforeach
                                <input type="hidden" name="min_price" id="min_price" value="{{ $priceFilter['min'] !== null ? $sliderStartMin : '' }}" />
                                <input type="hidden" name="max_price" id="max_price" value="{{ $priceFilter['max'] !== null ? $sliderStartMax : '' }}" />
                                <div class="price-range-slider">
                                    <div
                                        id="priceRangeSlider"
                                        data-min="{{ $sliderMin }}"
                                        data-max="{{ $sliderMax }}"
                                        data-start-min="{{ $sliderStartMin }}"
                                        data-start-max="{{ $sliderStartMax }}"
                                        data-form="price-filter-form"
                                    ></div>
                                </div>
                                <p class="price-filter__readout" aria-live="polite">
                                    <span id="price-readout-min">₹{{ number_format($sliderStartMin) }}</span>
                                    – <span id="price-readout-max">₹{{ number_format($sliderStartMax) }}</span>
                                </p>
                                @if ($hasPrice)
                                    <a class="price-filter__clear" href="{{ $link([], ['min_price', 'max_price']) }}">Clear price</a>
                                @endif
                            </form>
                        </details>

                        <details class="sf-filter" open>
                            <summary>Availability<x-frontend.icon name="chevron-down" :size="18" /></summary>
                            <ul class="sf-filter__list sf-filter__list--check">
                                <li><a href="{{ $inStockOnly ? $link([], ['in_stock']) : $link(['in_stock' => '1']) }}" @if ($inStockOnly) aria-current="true" @endif><span class="sf-tick" aria-hidden="true"></span>In stock only</a></li>
                            </ul>
                        </details>

                        @if ($hasRatings || $rating)
                            <details class="sf-filter" open>
                                <summary>Customer rating<x-frontend.icon name="chevron-down" :size="18" /></summary>
                                <ul class="sf-filter__list sf-filter__list--check">
                                    @foreach ([5, 4, 3, 2, 1] as $stars)
                                        <li><a href="{{ $rating === $stars ? $link([], ['rating']) : $link(['rating' => (string) $stars]) }}" @if ($rating === $stars) aria-current="true" @endif><span class="sf-tick" aria-hidden="true"></span>{{ $stars }} <span class="sf-stars" aria-hidden="true">★</span> {{ $stars < 5 ? '& up' : 'only' }}<span class="visually-hidden"> stars</span></a></li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif

                        @if ($tags->isNotEmpty())
                            <details class="sf-filter" open>
                                <summary>Popular tags<x-frontend.icon name="chevron-down" :size="18" /></summary>
                                <div class="sf-filter__tags">
                                    @foreach ($tags as $tag)
                                        <a href="{{ $tagSlug === $tag->slug ? $link([], ['tag']) : $link(['tag' => $tag->slug]) }}" class="tag-btn {{ $tagSlug === $tag->slug ? 'active' : '' }}" @if ($tagSlug === $tag->slug) aria-current="true" @endif>{{ $tag->name }}</a>
                                    @endforeach
                                </div>
                            </details>
                        @endif

                        @if ($shopPromo && $shopPromo->image && \Illuminate\Support\Facades\Storage::disk('public')->exists($shopPromo->image))
                                    {{-- Admin → CMS → Shop Promo Banner. Fixed frame (same area as the template banner); the image
                                         is cropped from the centre to fill it, never stretched. Hidden when none is active. --}}
                                    <div class="shop-item shop-promo">
                                        @php
                                            $promoTag = $shopPromo->hasLink() ? 'a' : 'div';
                                        @endphp
                                        <{{ $promoTag }}
                                            @if ($shopPromo->hasLink())
                                                href="{{ $shopPromo->destinationUrl() }}"
                                                @if ($shopPromo->opens_new_tab) target="_blank" rel="noopener" @endif
                                            @endif
                                            class="shop-promo__link"
                                        >
                                            <span class="shop-promo__frame">
                                                <img src="{{ \Illuminate\Support\Facades\Storage::url($shopPromo->image) }}" {{ image_sizes($shopPromo->image, '312px') }} alt="{{ $shopPromo->alt_text ?: ($shopPromo->title ?: 'Shop offer') }}" width="312" height="295" loading="lazy" decoding="async" />
                                            </span>
                                            @if ($shopPromo->title || $shopPromo->subtitle)
                                                <span class="shop-promo__caption">
                                                    @if ($shopPromo->title)<span class="shop-promo__title">{{ $shopPromo->title }}</span>@endif
                                                    @if ($shopPromo->subtitle)<span class="shop-promo__subtitle">{{ $shopPromo->subtitle }}</span>@endif
                                                </span>
                                            @endif
                                            @if ($shopPromo->button_text && $shopPromo->hasLink())
                                                <span class="shop-promo__cta">{{ $shopPromo->button_text }} →</span>
                                            @endif
                                        </{{ $promoTag }}>
                                    </div>
                                @endif

                        @if ($saleProducts->isNotEmpty())
                            {{-- Only genuinely discounted, priced products (ProductCatalogService::saleProducts) --}}
                            <div class="sf-sale">
                                <h2>Sale Products</h2>
                                @foreach ($saleProducts as $saleProduct)
                                    <a href="{{ route('products.show', $saleProduct->slug) }}" class="sf-sale__item">
                                        <img src="{{ storage_image_url($saleProduct->thumbnailImage()?->image, asset('images/placeholders/product.svg')) }}" {{ image_sizes($saleProduct->thumbnailImage()?->image, '72px') }} alt="" width="72" height="72" loading="lazy" />
                                        <span>
                                            <span class="sf-sale__name">{{ $saleProduct->name }}</span>
                                            <x-frontend.price :presentation="app(\App\Services\Storefront\PricePresenter::class)->forProduct($saleProduct)" />
                                        </span>
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <div class="shop__sidebar-foot sf-filters__foot d-lg-none">
                        <button type="button" class="button button--md w-100" data-panel-close>Show {{ number_format($products->total()) }} {{ \Illuminate\Support\Str::plural('product', $products->total()) }}</button>
                    </div>
                </aside>

                <div class="sf-shop__main">
                    <div class="sf-toolbar">
                        <button type="button" class="shop-filter-toggle d-lg-none" data-panel-open="filter" aria-controls="shop-filters" aria-expanded="false">
                            <x-frontend.icon name="filter" :size="20" />
                            <span>Filters</span>
                            @if ($activeFilterCount > 0)
                                <span class="shop-filter-toggle__count" aria-label="{{ $activeFilterCount }} active">{{ $activeFilterCount }}</span>
                            @endif
                        </button>
                        <p class="sf-toolbar__count" role="status"><span class="number">{{ number_format($products->total()) }}</span> {{ \Illuminate\Support\Str::plural('product', $products->total()) }}</p>
                        <form id="sort-form" method="GET" action="{{ $shopUrl }}" class="sf-sort">
                            @foreach ($kept as $name => $value)
                                @continue($name === 'sort')
                                <input type="hidden" name="{{ $name }}" value="{{ $value }}" />
                            @endforeach
                            <label for="sort-by-select">Sort by</label>
                            <select id="sort-by-select" name="sort" onchange="this.form.submit()">
                                @foreach (['newest' => 'Newest', 'price-asc' => 'Price: Low to High', 'price-desc' => 'Price: High to Low', 'name' => 'Name'] as $value => $label)
                                    <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <noscript><button type="submit" class="button button--md">Apply</button></noscript>
                        </form>
                    </div>

                    @if ($chips->isNotEmpty())
                        <div class="sf-chips" role="group" aria-label="Active filters">
                            @foreach ($chips as [$label, $removeUrl])
                                <a href="{{ $removeUrl }}" class="sf-chip" aria-label="Remove filter: {{ $label }}">{{ $label }}<x-frontend.icon name="close" :size="16" /></a>
                            @endforeach
                            <a href="{{ $clearFiltersUrl }}" class="sf-chips__clear">Clear all</a>
                        </div>
                    @endif

                    @if ($products->isNotEmpty())
                        <div class="shop__product-items sf-grid sf-grid--3">
                            @foreach ($products as $product)
                                <x-frontend.product-card :product="$product" source="shop" :heading-level="2" />
                            @endforeach
                        </div>
                        {{ $products->onEachSide(2)->links('vendor.pagination.shop') }}
                    @else
                        <div class="shop__product-items sf-empty">
                            <x-frontend.icon name="search" :size="36" />
                            <h2>No products match {{ $searchTerm !== '' && $activeFilterCount === 0 ? 'your search' : 'these filters' }}</h2>
                            <p>Try a different word, a wider price range, or fewer filters.</p>
                            @if ($activeFilterCount > 0 || $searchTerm !== '')
                                <a href="{{ route('shop') }}" class="button button--md">Clear filters and search</a>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>
    <link rel="stylesheet" href="{{ asset('lib/css/nouislider.min.css') }}" />
        <script src="{{ asset('lib/js/nouislider.min.js') }}"></script>
        <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
        <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
        <script src="{{ admin_asset('js/main.js') }}"></script>
        <script src="{{ admin_asset('js/cart.js') }}"></script>
        <script src="{{ admin_asset('js/wishlist.js') }}"></script>
        <script src="{{ admin_asset('js/share.js') }}"></script>
        <script>
            // Wires the noUiSlider price range (created in main.js from the data-* attributes) to the hidden
            // min_price/max_price inputs: live ₹ readout while dragging, submit on release. A handle left at the end
            // of the range sends no bound at all, so the URL only carries a price the shopper actually chose.
            document.addEventListener('DOMContentLoaded', function () {
                var slider = document.getElementById('priceRangeSlider');
                if (! slider || ! slider.noUiSlider) {
                    return;
                }

                var form = document.getElementById(slider.dataset.form);
                var minInput = document.getElementById('min_price');
                var maxInput = document.getElementById('max_price');
                var readMin = document.getElementById('price-readout-min');
                var readMax = document.getElementById('price-readout-max');
                var lowest = parseInt(slider.dataset.min, 10);
                var highest = parseInt(slider.dataset.max, 10);
                var rupees = function (value) { return '₹' + Math.round(value).toLocaleString('en-IN'); };

                slider.noUiSlider.on('update', function (values) {
                    readMin.textContent = rupees(values[0]);
                    readMax.textContent = rupees(values[1]);
                });

                slider.noUiSlider.on('change', function (values) {
                    var min = Math.floor(parseFloat(values[0]));
                    var max = Math.ceil(parseFloat(values[1]));
                    minInput.value = min > lowest ? min : '';
                    maxInput.value = max < highest ? max : '';
                    minInput.disabled = minInput.value === '';
                    maxInput.disabled = maxInput.value === '';
                    form.submit();
                });
            });
        </script>
</x-layouts.app>
