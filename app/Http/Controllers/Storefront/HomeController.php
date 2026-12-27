<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Blog;
use App\Models\Category;
use App\Models\HomeBanner;
use App\Models\Page;
use App\Models\Reel;
use App\Models\Testimonial;
use App\Services\News\EnvironmentalNewsService;
use App\Services\Storefront\HomeSeo;
use App\Services\Storefront\ProductCatalogService;
use App\Services\Storefront\StorefrontSettings;
use Illuminate\View\View;

class HomeController extends Controller
{
    /** Cards per section. A thinner catalogue simply shows fewer real cards; nothing is padded out. */
    private const CATEGORY_LIMIT = 12;

    private const POPULAR_PRODUCTS_LIMIT = 8;

    private const FEATURED_PRODUCTS_LIMIT = 8;

    private const NEW_ARRIVALS_LIMIT = 4;

    private const HOT_DEALS_LIMIT = 8;

    private const COLLECTION_LIMIT = 8;

    private const REELS_LIMIT = 8;

    private const NEWS_LIMIT = 9;

    public function index(ProductCatalogService $catalog, EnvironmentalNewsService $news, StorefrontSettings $settings, HomeSeo $seo): View
    {
        // Sections an admin switched off (Settings → Storefront & Offers) are not queried at all.
        $when = fn (string $section, callable $load) => $settings->showHomeSection($section) ? $load() : collect();

        return view('home', $seo->data() + [
            // One slideshow, fully admin-managed (Admin → CMS → Homepage
            // Banners); every slide resolves its own click-through.
            'banners' => HomeBanner::query()->section(HomeBanner::SECTION_HERO)->active()->ordered()->with(['product:id,slug', 'category:id,slug', 'tag:id,slug'])->get(),
            'benefits' => HomeBanner::query()->section(HomeBanner::SECTION_BENEFIT)->active()->ordered()->with(['product:id,slug', 'category:id,slug', 'tag:id,slug'])->get(),
            'homeCategories' => $when('categories', fn () => Category::query()->active()->ordered()->limit(self::CATEGORY_LIMIT)
                ->withCount(['products as public_products_count' => fn ($q) => $q->where('status', 'active')])->get()),
            'priceBands' => $when('price_bands', fn () => collect($catalog->priceBands())),
            'popularProducts' => $when('popular', fn () => $catalog->bestSellers(self::POPULAR_PRODUCTS_LIMIT)),
            'newProducts' => $when('new_arrivals', fn () => $catalog->newArrivals(self::NEW_ARRIVALS_LIMIT)),
            'featuredProducts' => $when('featured', fn () => $catalog->featured(self::FEATURED_PRODUCTS_LIMIT)),
            'dealProducts' => $when('deals', fn () => $catalog->dealsProducts(self::HOT_DEALS_LIMIT)),
            'bioEnzymeProducts' => $when('collections', fn () => $catalog->byTagSlug(ProductCatalogService::TAG_BIO_ENZYME, self::COLLECTION_LIMIT)),
            'lowestPriceProducts' => $when('collections', fn () => $catalog->byTagSlug(ProductCatalogService::TAG_LOWEST_PRICE_365, self::COLLECTION_LIMIT)),
            'reels' => $when('reels', fn () => Reel::query()->active()->ordered()
                ->with(['product.variants' => fn ($q) => $q->where('status', 'active')->orderByDesc('is_default')->orderBy('sort_order'), 'product.variants.images'])
                ->limit(self::REELS_LIMIT)->get()),
            'instagramUrl' => $settings->showHomeSection('reels') ? $settings->instagramUrl() : null,
            'freeShippingLabel' => $settings->formatMoney($settings->freeShippingThreshold()),
            // The brand introduction is the first lines of the admin's own "Our Story" page, never invented copy.
            'storyPage' => $settings->showHomeSection('story') ? Page::query()->where('slug', 'our-story')->where('status', 'active')->first() : null,
            'showTestimonials' => $settings->showHomeSection('testimonials') && Testimonial::query()->where('status', 'active')->exists(),
            'environmentalNews' => $when('news', fn () => $news->latest(self::NEWS_LIMIT)),
            // Fallback for the Latest News section when the external feed has nothing: real blog posts.
            'latestBlogs' => $when('news', fn () => Blog::query()->published()->with(['category', 'author'])->latest('published_at')->limit(6)->get()),
        ]);
    }
}
