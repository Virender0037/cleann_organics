<x-layouts.app :meta-title="$metaTitle" :meta-description="$metaDescription" :canonical-url="$canonicalUrl">
    @foreach ($structuredData as $data)
        <script type="application/ld+json">{!! json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @endforeach
    @php($tagUrl = fn (string $slug) => route('shop', ['tag' => $slug]))
    <h1 class="visually-hidden">{{ \App\Models\Setting::cached('general')['site_name'] ?? 'Cleann Organics' }}</h1>

    <x-frontend.home-hero :banners="$banners" />
    <x-frontend.home-benefits :items="$benefits" :threshold="$freeShippingLabel" />

    @if ($homeCategories->isNotEmpty())
    <section class="popular-categories section section--md">
        <div class="container">
            <div class="sf-head">
                <h2 class="sf-head__title">Shop by category</h2>
                <a href="{{ route('shop') }}" class="sf-head__link">All products<x-frontend.icon name="arrow-right" :size="18" /></a>
            </div>
            <div class="sf-cats">
                @foreach ($homeCategories as $homeCategory)
                    <a href="{{ route('category.show', $homeCategory->slug) }}" class="sf-cat">
                        <span class="sf-cat__img"><img src="{{ storage_image_url($homeCategory->image, asset('images/placeholders/product.svg')) }}" {{ image_sizes($homeCategory->image, '160px') }} alt="" width="200" height="200" loading="lazy" decoding="async" style="max-width:100%;"></span>
                        <span class="sf-cat__name">{{ $homeCategory->name }}</span>
                        @if ($homeCategory->public_products_count > 0)
                            <span class="sf-cat__count">{{ $homeCategory->public_products_count }} {{ \Illuminate\Support\Str::plural('product', $homeCategory->public_products_count) }}</span>
                        @endif
                    </a>
                @endforeach
            </div>
        </div>
    </section>
    @endif

    <x-frontend.home-product-row title="Popular products" section-class="popular-products section section--md" :products="$popularProducts" :view-all-url="route('shop')" />
    <x-frontend.home-price-bands :bands="$priceBands" />
    <x-frontend.home-product-row title="100% Bio-Enzyme Products" :products="$bioEnzymeProducts" :view-all-url="$tagUrl(\App\Services\Storefront\ProductCatalogService::TAG_BIO_ENZYME)" />
    <x-frontend.home-product-row title="365 Days Lowest Price" section-class="home-collection home-collection--lowest section section--md" :products="$lowestPriceProducts" :view-all-url="$tagUrl(\App\Services\Storefront\ProductCatalogService::TAG_LOWEST_PRICE_365)" />
    <x-frontend.home-product-row title="Sale of the Month" section-class="deals section--gray section--lg" :products="$dealProducts" :view-all-url="route('shop')" />
    <x-frontend.home-product-row title="New Arrivals" section-class="new-arrivals section section--md" :products="$newProducts" :view-all-url="route('shop', ['sort' => 'newest'])" />
    <x-frontend.home-product-row title="Featured Products" section-class="section section--lg featured" :products="$featuredProducts" :view-all-url="route('shop')" />

    @php($storyText = $storyPage ? \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/h[1-6]|\/li)[^>]*>/i', ' ', (string) $storyPage->content)), ENT_QUOTES | ENT_HTML5))), 320) : '')
    {{-- A stand-in text is for the owner, not for shoppers (Admin → Content review lists it). --}}
    @if ($storyText !== '' && ! str_contains(strtoupper($storyText), 'PLACEHOLDER'))
    <section class="sf-story section section--lg">
        <div class="container">
            <div class="sf-story__in">
                <x-frontend.icon name="leaf" :size="40" />
                <div>
                    <h2 class="sf-head__title">{{ $storyPage->title }}</h2>
                    <p>{{ $storyText }}</p>
                    <a href="{{ route('our-story') }}" class="button button--md button--outline">Read our story</a>
                </div>
            </div>
        </div>
    </section>
    @endif

    @if ($environmentalNews->isNotEmpty() || $latestBlogs->isNotEmpty())
        <section class="news section section--lg">
            <div class="container">
                <div class="sf-head"><h2 class="sf-head__title">Latest News</h2></div>
                <div class="news-slider-wrap">
                    <button type="button" class="arrows__btn news-slider-prev" aria-label="Previous news articles">
                        <svg width="17" height="14" viewBox="0 0 17 14" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M1.25 7.22607H16.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                            <path d="M7.30005 1.20117L1.25005 7.22517L7.30005 13.2502" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </button>
                    <div class="news-slider--one swiper-container">
                    <div class="swiper-wrapper">
                        @if ($environmentalNews->isNotEmpty())
                            @foreach ($environmentalNews as $article)
                                <div class="swiper-slide">
                                    <div class="cards-blog">
                                        <div class="cards-blog__img-wrapper">
                                            <img
                                                src="{{ $article->image_url ?? asset('images/blogs/blog-01.png') }}"
                                                alt="{{ $article->title }}"
                                                onerror="this.onerror=null;this.src='{{ asset('images/blogs/blog-01.png') }}'"
                                            >
                                            @if ($article->published_at)
                                                <div class="date">
                                                    <h3 class="font-body--xxl-500">{{ $article->published_at->format('d') }}</h3>
                                                    <span class="font-body--sm-500">{{ $article->published_at->format('M') }}</span>
                                                </div>
                                            @endif
                                        </div>
                                        <div class="cards-blog__info">
                                            <div class="cards-blog__info-tags d-flex">
                                                @if ($article->category)
                                                    <div class="cards-blog__info-tags-item">
                                                        <span>
                                                            <svg width="20" height="21" viewBox="0 0 20 21" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                                <path
                                                                    d="M17.1583 11.6748L11.1833 17.6498C11.0285 17.8048 10.8447 17.9277 10.6424 18.0116C10.4401 18.0955 10.2232 18.1386 10.0042 18.1386C9.78513 18.1386 9.56825 18.0955 9.36592 18.0116C9.16359 17.9277 8.97978 17.8048 8.82499 17.6498L1.66666 10.4998V2.1665H9.99999L17.1583 9.32484C17.4687 9.63711 17.643 10.0595 17.643 10.4998C17.643 10.9401 17.4687 11.3626 17.1583 11.6748V11.6748Z"
                                                                    stroke="currentColor"
                                                                    stroke-width="1.2"
                                                                    stroke-linecap="round"
                                                                    stroke-linejoin="round"
                                                                />
                                                                <path d="M5.83331 6.33301H5.84165" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                                            </svg>
                                                        </span>
                                                        {{ $article->category }}
                                                    </div>
                                                @endif
                                                @if ($article->source)
                                                    <div class="cards-blog__info-tags-item">
                                                        <span>
                                                            <svg width="14" height="17" viewBox="0 0 14 17" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                                <path
                                                                    d="M6.99993 7.66667C8.84088 7.66667 10.3333 6.17428 10.3333 4.33333C10.3333 2.49238 8.84088 1 6.99993 1C5.15898 1 3.6666 2.49238 3.6666 4.33333C3.6666 6.17428 5.15898 7.66667 6.99993 7.66667Z"
                                                                    stroke="currentColor"
                                                                    stroke-width="1.2"
                                                                />
                                                                <path
                                                                    d="M9.49995 10.1665H4.49995C2.19828 10.1665 0.137447 12.2915 1.65161 14.024C2.68161 15.2023 4.38495 15.9998 6.99995 15.9998C9.61495 15.9998 11.3174 15.2023 12.3474 14.024C13.8624 12.2907 11.8008 10.1665 9.49995 10.1665Z"
                                                                    stroke="currentColor"
                                                                    stroke-width="1.2"
                                                                />
                                                            </svg>
                                                        </span>
                                                        {{ $article->source }}
                                                    </div>
                                                @endif
                                                @if ($article->published_at)
                                                    <div class="cards-blog__info-tags-item">
                                                        <span>
                                                            {{-- Relative publish time — replaces the old fake "65 Comments"
                                                                 count, which has no real equivalent for an external article. --}}
                                                            <svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                                <circle cx="8" cy="8" r="6.5" stroke="currentColor" stroke-width="1.2" />
                                                                <path d="M8 4.5V8L10.5 9.5" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" />
                                                            </svg>
                                                        </span>
                                                        {{ $article->published_at->diffForHumans() }}
                                                    </div>
                                                @endif
                                            </div>
                                            <a href="{{ $article->article_url }}" class="blog-title font-body--xl-500" target="_blank" rel="noopener noreferrer">{{ $article->title }}</a>
                                            <a href="{{ $article->article_url }}" target="_blank" rel="noopener noreferrer">
                                                Read More
                                                <span>
                                                    <svg width="17" height="15" viewBox="0 0 17 15" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                        <path d="M16 7.50049H1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                                        <path d="M9.95001 1.47559L16 7.49959L9.95001 13.5246" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                                    </svg>
                                                </span>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        @else
                            {{-- External news feed unavailable: show the store's own latest published blog posts
                                 (real content from Admin → CMS → Blogs) instead of hardcoded template cards. --}}
                            @foreach ($latestBlogs as $latestBlog)
                                <div class="swiper-slide">
                                    <x-frontend.blog-card :blog="$latestBlog" />
                                </div>
                            @endforeach
                        @endif
                    </div>
                    <div class="swiper-pagination"></div>
                    </div>
                    <button type="button" class="arrows__btn news-slider-next" aria-label="Next news articles">
                        <svg width="17" height="15" viewBox="0 0 17 15" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M16 7.50049H1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                            <path d="M9.95001 1.47559L16 7.49959L9.95001 13.5246" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </button>
                </div>
            </div>
        </section>
        @endif

    @if ($showTestimonials)
    <section class="testimonial section section--lg">
        <div class="container">
            <div class="sf-head">
                <h2 class="sf-head__title">What customers say</h2>
                <div class="arrows">
                        <button class="arrows__btn swiper-button--prev" type="button" aria-label="Previous testimonials">
                            <svg width="17" height="14" viewBox="0 0 17 14" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M1.25 7.22607H16.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                <path d="M7.30005 1.20117L1.25005 7.22517L7.30005 13.2502" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </button>
                        <button class="arrows__btn swiper-button--next" type="button" aria-label="Next testimonials">
                            <svg width="17" height="15" viewBox="0 0 17 15" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M16 7.50049H1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                <path d="M9.95001 1.47559L16 7.49959L9.95001 13.5246" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </button>
                    </div>
            </div>
            <x-frontend.testimonials />
        </div>
    </section>
    @endif

    <x-frontend.home-reels :reels="$reels" :instagram-url="$instagramUrl" />
    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
            <script src="{{ asset('lib/js/swiper-bundle.min.js') }}"></script>
        <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
            <script src="{{ admin_asset('js/main.js') }}"></script>
        <script src="{{ admin_asset('js/home1.js') }}"></script>
        <script src="{{ admin_asset('js/wishlist.js') }}"></script>
        <script src="{{ admin_asset('js/cart.js') }}"></script>
    <script src="{{ admin_asset('js/share.js') }}"></script>
</x-layouts.app>



