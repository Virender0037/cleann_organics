<?php

namespace App\Services\Storefront;

use App\Models\Category;
use App\Models\HomeBanner;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\Tag;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Centralizes the Shop and Category listing query — public-visibility rule,
 * eager loading, search/filter/sort, and pagination — so both pages share
 * one implementation instead of duplicating it.
 */
class ProductCatalogService
{
    private const PER_PAGE = 12;

    /**
     * A product's "starting price" for the price filter, sort and "Explore
     * Our Range" bands: the cheapest active variant's smallest-quantity
     * price — exactly the price PricePresenter puts on the product card, so
     * a product listed under "max ₹50" never shows a higher number. For a
     * non-tiered variant that is single_price; for a tiered variant it is
     * the price of its lowest-quantity valid tier (quantity > 0 and a
     * price), the cheaper one if two tiers share that quantity — the same
     * rule as ProductVariant::pricingTiers()/headlineTier(). Bulk tiers are
     * never the starting price.
     *
     * Written as a CASE waterfall rather than MySQL's LEAST()/SQLite's
     * multi-arg MIN() (the two aren't interchangeable — MySQL's MIN() is
     * aggregate-only, SQLite has no LEAST()) so the exact same SQL runs
     * against both the app's MySQL database and the in-memory SQLite used
     * by the test suite. MIN() across a product's variants, plus NULLS
     * handled explicitly, keep a product with no valid variant price out
     * of price filters/sorts rather than crashing them.
     */
    private const EFFECTIVE_PRICE_SUBQUERY = <<<'SQL'
        (
            SELECT MIN(
                CASE
                    WHEN pv.enable_tiered_pricing = 0 THEN pv.single_price
                    ELSE CASE
                        WHEN pv.single_price IS NOT NULL AND pv.single_quantity > 0
                            AND (pv.standard_price IS NULL OR pv.standard_quantity IS NULL OR pv.standard_quantity <= 0
                                OR pv.single_quantity < pv.standard_quantity
                                OR (pv.single_quantity = pv.standard_quantity AND pv.single_price <= pv.standard_price))
                            AND (pv.discount_price IS NULL OR pv.discount_quantity IS NULL OR pv.discount_quantity <= 0
                                OR pv.single_quantity < pv.discount_quantity
                                OR (pv.single_quantity = pv.discount_quantity AND pv.single_price <= pv.discount_price))
                            THEN pv.single_price
                        WHEN pv.standard_price IS NOT NULL AND pv.standard_quantity > 0
                            AND (pv.discount_price IS NULL OR pv.discount_quantity IS NULL OR pv.discount_quantity <= 0
                                OR pv.standard_quantity < pv.discount_quantity
                                OR (pv.standard_quantity = pv.discount_quantity AND pv.standard_price <= pv.discount_price))
                            THEN pv.standard_price
                        WHEN pv.discount_price IS NOT NULL AND pv.discount_quantity > 0
                            THEN pv.discount_price
                    END
                END
            )
            FROM product_variants pv
            WHERE pv.product_id = products.id
                AND pv.status = 'active'
                AND pv.deleted_at IS NULL
        )
        SQL;

    /**
     * Average rating of a product's APPROVED, non-deleted reviews — the same
     * value withAvg('reviews as approved_average_rating') selects, written as
     * a correlated scalar subquery so the rating filter can live in WHERE.
     */
    private const APPROVED_RATING_SUBQUERY = "(SELECT AVG(pr.rating) FROM product_reviews pr WHERE pr.product_id = products.id AND pr.status = 'approved' AND pr.deleted_at IS NULL)";

    public function paginate(Request $request, ?Category $category = null): LengthAwarePaginator
    {
        $query = $this->baseQuery();

        if ($category) {
            $query->where('category_id', $category->id);
        } elseif ($categorySlug = $this->stringParam($request, 'category')) {
            $query->whereHas('category', fn (Builder $q) => $q->active()->where('slug', $categorySlug));
        }

        if ($tagSlug = $this->stringParam($request, 'tag')) {
            $query->whereHas('tags', fn (Builder $q) => $q->where('slug', $tagSlug));
        }

        if ($search = $this->stringParam($request, 'search')) {
            $query->where(function (Builder $q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhereHas('variants', fn (Builder $vq) => $vq->where('sku', 'like', "%{$search}%"));
            });
        }

        if ($this->inStockOnly($request)) {
            $query->whereHas('variants', fn (Builder $q) => $this->purchasable($q));
        }

        ['min' => $minPrice, 'max' => $maxPrice] = $this->priceFilter($request);

        // Price and rating filters are plain WHERE conditions on the same
        // correlated subqueries the listing already SELECTs (one row per
        // product by construction) — deliberately NOT GROUP BY + HAVING.
        // Grouping products.* by id is rejected by MySQL/MariaDB under
        // ONLY_FULL_GROUP_BY (error 1055: MariaDB has no functional-
        // dependence detection) and it also broke the pagination count
        // query. Without GROUP BY the query is valid in every sql_mode and
        // on SQLite, with unchanged results, ordering and pagination.
        //
        // The bound value is wrapped in CAST(? AS DECIMAL(10,2)) because
        // PDO's SQLite driver binds a PHP float without numeric affinity
        // when it is compared against a subquery (confirmed: float bindings
        // silently matched nothing). DECIMAL(10,2) matches the variant
        // price columns and is the one numeric cast both MySQL and SQLite
        // accept (MySQL has no CAST AS REAL; a bare DECIMAL would truncate).
        if (($rating = $this->stringParam($request, 'rating')) !== null && ctype_digit($rating)) {
            $query->whereRaw(self::APPROVED_RATING_SUBQUERY.' >= CAST(? AS DECIMAL(10,2))', [min(5, (int) $rating)]);
        }

        if ($minPrice !== null || $maxPrice !== null) {
            $query->whereRaw(self::EFFECTIVE_PRICE_SUBQUERY.' >= CAST(? AS DECIMAL(10,2))', [$minPrice ?? 0]);

            if ($maxPrice !== null) {
                $query->whereRaw(self::EFFECTIVE_PRICE_SUBQUERY.' <= CAST(? AS DECIMAL(10,2))', [$maxPrice]);
            }
        }

        $this->applySort($query, (string) $this->stringParam($request, 'sort'));

        return $query->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * A query-string value only when it is a non-empty string: ?tag[]=x (an array) is ignored rather than crashing
     * the page with "Array to string conversion".
     */
    private function stringParam(Request $request, string $key): ?string
    {
        $value = $request->input($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** The Shop's availability filter: ?in_stock=1 (anything else means "show everything"). */
    public function inStockOnly(Request $request): bool
    {
        return $this->stringParam($request, 'in_stock') === '1';
    }

    /** The same rule as ProductVariant::isPurchasable(), in SQL. */
    private function purchasable(Builder $query): Builder
    {
        return $query->where('status', 'active')->where('stock_status', 'in_stock')->where('stock_quantity', '>', 0);
    }

    /**
     * Categories for the header menu and the footer: active ones with at least one public product first in line, so
     * the menu never leads to an empty page. Loaded once per request (both the header and the footer ask).
     */
    public function navCategories(Request $request): Collection
    {
        if (! $request->attributes->has('storefront.nav-categories')) {
            $request->attributes->set('storefront.nav-categories', Category::query()
                ->active()
                ->whereHas('products', fn (Builder $q) => $q->where('status', 'active'))
                ->ordered()
                ->limit(14)
                ->get(['id', 'name', 'slug', 'image']));
        }

        return $request->attributes->get('storefront.nav-categories');
    }

    /**
     * Search-box suggestions: products whose name (or SKU) contains the term, names that START with it first, plus
     * matching categories. Two small limited queries; the full results page stays the Shop search.
     *
     * @return array{products: Collection, categories: Collection}
     */
    public function suggest(string $term, int $limit = 6): array
    {
        $like = addcslashes($term, '%_\\');

        return [
            'products' => $this->productCardQuery()
                ->where(fn (Builder $q) => $q->where('name', 'like', "%{$like}%")
                    ->orWhereHas('variants', fn (Builder $vq) => $vq->where('status', 'active')->where('sku', 'like', "%{$like}%")))
                ->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', ["{$like}%"])
                ->orderBy('name')
                ->limit($limit)
                ->get(),
            'categories' => Category::query()->active()
                ->whereHas('products', fn (Builder $q) => $q->where('status', 'active'))
                ->where('name', 'like', "%{$like}%")
                ->ordered()->limit(3)->get(['id', 'name', 'slug']),
        ];
    }

    /** Homepage "New Arrivals": products the admin marked as latest, newest first. Empty (section hidden) if none. */
    public function newArrivals(int $limit = 8)
    {
        return $this->productCardQuery()->where('is_latest', true)->orderByDesc('created_at')->limit($limit)->get();
    }

    /**
     * Everything the Shop / category sidebar needs besides the listing itself — shared by ShopController and
     * CategoryController so the two pages can never drift apart.
     *
     * @return array<string, mixed>
     */
    public function sidebar(Request $request): array
    {
        return [
            'categories' => Category::query()->active()->ordered()->get(),
            'categoryCounts' => $this->categoryProductCounts(),
            // Only tags that lead to at least one product a shopper can open.
            'tags' => Tag::query()->where('status', 'active')->whereHas('products', fn (Builder $q) => $q->where('products.status', 'active'))->orderBy('name')->get(),
            'hasRatings' => ProductReview::query()->where('status', 'approved')->exists(),
            'saleProducts' => $this->saleProducts(),
            'priceBounds' => $this->priceBounds(),
            'priceFilter' => $this->priceFilter($request),
            'inStockOnly' => $this->inStockOnly($request),
            'shopPromo' => HomeBanner::query()->active()->section(HomeBanner::SECTION_SHOP_PROMO)->with(['product', 'category', 'tag'])->ordered()->first(),
        ];
    }

    /**
     * The min/max price the shopper asked for, made safe: non-numeric, negative or array values are ignored (as if
     * absent) and an inverted range is swapped — so ?min_price=abc or ?min_price=500&max_price=100 can never produce a
     * silent empty listing or NaN in the slider. Used by both the query and the sidebar, so they always agree.
     *
     * @return array{min: ?float, max: ?float}
     */
    public function priceFilter(Request $request): array
    {
        $read = function (string $key) use ($request): ?float {
            $value = $request->input($key);

            return is_numeric($value) && is_finite((float) $value) && (float) $value >= 0 ? round((float) $value, 2) : null;
        };

        $min = $read('min_price');
        $max = $read('max_price');

        if ($min !== null && $max !== null && $min > $max) {
            [$min, $max] = [$max, $min];
        }

        return ['min' => $min, 'max' => $max];
    }

    /**
     * The Shop sidebar's "Sale Products": only products that are genuinely discounted right now (the same rule as the
     * homepage deals — a priced default variant whose headline tier has a compare price), so the list never shows a
     * product without a price or one that is not actually on sale. Empty — and the widget hidden — when nothing is.
     *
     * Finding them scans a candidate pool in PHP, which is too heavy for every Shop/category request: the matching
     * ids are cached for 5 minutes and the cards themselves are always loaded fresh (current price, stock, rating).
     */
    public function saleProducts(int $limit = 3)
    {
        $ids = Cache::remember('storefront.sale-product-ids.'.$limit, now()->addMinutes(5), fn () => $this->dealsProducts($limit)->pluck('id')->all());

        if ($ids === []) {
            return collect();
        }

        return $this->productCardQuery()
            ->whereIn('products.id', $ids)
            ->get()
            ->sortBy(fn (Product $product) => array_search($product->id, $ids, true))
            ->values();
    }

    /**
     * The homepage's "Popular Products" section: real best-sellers (falling back to featured, then
     * newest) instead of the old hardcoded fake products. There is no
     * is_popular flag and order-item sales volume isn't aggregated anywhere
     * yet, so "popular" deliberately uses this best-seller -> featured ->
     * newest waterfall rather than inventing another notion of popularity.
     */
    public function bestSellers(int $limit = 3)
    {
        return $this->productCardQuery()
            ->orderByDesc('is_best_seller')
            ->orderByDesc('is_featured')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Homepage "Featured Products": public products explicitly flagged
     * is_featured by the admin, newest first.
     */
    public function featured(int $limit = 6)
    {
        return $this->productCardQuery()
            ->where('is_featured', true)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Homepage "Sale of the Month" / Shop "Sale Products": public products
     * PricePresenter shows a genuine discount for (an enabled variant MRP
     * above the selling price, or a same-quantity tier price cut).
     *
     * That check can't be expressed as a portable single SQL WHERE clause
     * (tier collapsing and the display switch are PHP-side), so a bounded candidate
     * pool (newest-first, capped well above any realistic $limit) is loaded
     * with the normal eager loads and filtered/trimmed in PHP. Worst case
     * (no discounted product in the pool) this returns an empty collection
     * rather than scanning the whole catalog.
     */
    public function dealsProducts(int $limit = 12, int $candidatePoolSize = 100)
    {
        return $this->productCardQuery()
            ->orderByDesc('created_at')
            ->limit($candidatePoolSize)
            ->get()
            // Discounted = PricePresenter shows a "% OFF" for it (an enabled MRP above the price, or a same-quantity
            // tier price cut) — exactly what the card then displays, so a "deal" never shows without its discount.
            ->filter(fn (Product $product) => (app(PricePresenter::class)->forProduct($product)['percent'] ?? null) !== null)
            ->take($limit)
            ->values();
    }

    /**
     * Admin-managed homepage collections are ordinary Product Tags (Admin →
     * Catalog → Product Tags): create a tag with one of these slugs and
     * attach products to it. No new table, and the same tag already filters
     * the Shop via /shop?tag={slug}.
     */
    public const TAG_BIO_ENZYME = 'bio-enzyme';

    public const TAG_LOWEST_PRICE_365 = '365-days-lowest-price';

    /** "Explore Our Range" price ceilings, in rupees (lowest first). */
    public const PRICE_BANDS = [10, 50, 99];

    /**
     * Public products carrying the given tag, newest first — for the
     * homepage's tag-driven collection rows. Empty (and the section hidden)
     * until the admin creates the tag and attaches products.
     */
    public function byTagSlug(string $slug, int $limit = 8)
    {
        return $this->productCardQuery()
            ->whereHas('tags', fn (Builder $q) => $q->where('slug', $slug))
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * One entry per "Explore Our Range" band: how many public products have a
     * starting price at or below the ceiling, plus a representative
     * thumbnail. The price used is EFFECTIVE_PRICE_SUBQUERY — identical to
     * what the Shop's max_price filter uses, so the count always matches
     * what the linked shop page will actually list.
     *
     * @param  array<int, int|float>  $ceilings
     * @return array<int, array{max: int|float, count: int, image: ?string}>
     */
    public function priceBands(array $ceilings = self::PRICE_BANDS): array
    {
        return array_map(function ($max) {
            // CAST(? AS DECIMAL) — see the float-binding note in paginate().
            $within = fn () => Product::query()->public()
                ->whereRaw('('.self::EFFECTIVE_PRICE_SUBQUERY.') <= CAST(? AS DECIMAL(10,2))', [$max]);

            $sample = $within()->with('variants.images')->orderByDesc('is_best_seller')->orderByDesc('created_at')->first();

            return [
                'max' => $max,
                'count' => $within()->count(),
                'image' => $sample?->thumbnailImage()?->image,
            ];
        }, $ceilings);
    }

    /**
     * Eager loads/aggregates shared by every "product-card ready" homepage
     * list (bestSellers/featured/dealsProducts): active default-first
     * variants + their images (for pricing/stock/thumbnail) and approved-only
     * review aggregates (for <x-frontend.product-card>'s rating/review
     * count) — the same shape baseQuery() already loads for the Shop grid.
     */
    private function productCardQuery(): Builder
    {
        return Product::query()
            ->public()
            ->with([
                'category:id,name,slug',
                'variants' => fn ($q) => $q->where('status', 'active')->orderByDesc('is_default')->orderBy('sort_order'),
                'variants.images',
                'visibleMarketplacePrices',
            ])
            ->withCount(['reviews as approved_review_count' => fn (Builder $q) => $q->where('status', 'approved')])
            ->withAvg(['reviews as approved_average_rating' => fn (Builder $q) => $q->where('status', 'approved')], 'rating');
    }

    /**
     * The overall [min, max] "starting price" (see EFFECTIVE_PRICE_SUBQUERY)
     * across every publicly visible product, used to bound the shop
     * sidebar's price slider. Falls back to a sane default range when the
     * catalog has no priced products yet, rather than handing the slider a
     * null/null range.
     *
     * @return array{min: float, max: float}
     */
    public function priceBounds(): array
    {
        // EFFECTIVE_PRICE_SUBQUERY is itself a correlated per-product scalar
        // subquery (already parenthesized) — it must be wrapped in its OWN
        // extra parens before an outer MIN()/MAX() aggregate can take it as
        // an argument, or the database sees a bare "MIN(SELECT ...)" and
        // rejects it as a syntax error rather than an aggregate-of-subquery.
        $row = Product::query()
            ->public()
            ->selectRaw('MIN('.self::EFFECTIVE_PRICE_SUBQUERY.') as lowest')
            ->selectRaw('MAX('.self::EFFECTIVE_PRICE_SUBQUERY.') as highest')
            ->first();

        $min = $row?->lowest !== null ? (float) $row->lowest : 0.0;
        $max = $row?->highest !== null ? (float) $row->highest : 1000.0;

        return ['min' => $min, 'max' => $max > $min ? $max : $min + 1];
    }

    /**
     * Category product counts for the sidebar, scoped to publicly visible
     * products only — a single grouped query rather than one per category.
     *
     * @return array<int, int> category_id => count
     */
    public function categoryProductCounts(): array
    {
        return Product::query()
            ->public()
            ->select('category_id', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('category_id')
            ->pluck('aggregate', 'category_id')
            ->all();
    }

    private function baseQuery(): Builder
    {
        return Product::query()
            ->public()
            ->with([
                'category:id,name,slug',
                'variants' => fn ($q) => $q->where('status', 'active')->orderByDesc('is_default')->orderBy('sort_order'),
                'variants.images',
                'visibleMarketplacePrices',
                'tags:id,name,slug',
            ])
            ->withCount(['reviews as approved_review_count' => fn (Builder $q) => $q->where('status', 'approved')])
            ->withAvg(['reviews as approved_average_rating' => fn (Builder $q) => $q->where('status', 'approved')], 'rating')
            ->addSelect(DB::raw(self::EFFECTIVE_PRICE_SUBQUERY.' as effective_min_price'));
    }

    private function applySort(Builder $query, string $sort): void
    {
        match ($sort) {
            'price-asc' => $query->orderByRaw('effective_min_price IS NULL')->orderBy('effective_min_price'),
            'price-desc' => $query->orderByRaw('effective_min_price IS NULL')->orderByDesc('effective_min_price'),
            'name' => $query->orderBy('name'),
            default => $query->orderByDesc('created_at'),
        };
    }
}
