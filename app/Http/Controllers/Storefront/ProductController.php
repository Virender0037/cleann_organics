<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Shipping\NimbusPostService;
use App\Services\Storefront\MarketplaceComparison;
use App\Services\Storefront\PricePresenter;
use App\Services\Storefront\ReviewEligibility;
use App\Services\Storefront\StorefrontSettings;
use App\Services\Storefront\WishlistService;
use App\Support\ImageSizes;
use App\Support\ProductUrls;
use App\Support\SlugHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(private readonly WishlistService $wishlist) {}

    /**
     * Looked up manually rather than via {product:slug} implicit binding —
     * see CategoryController::show() for why: the admin catalog routes bind
     * the same `{product}` parameter name to a numeric id, and a model-level
     * resolveRouteBinding() override would break those.
     */
    public function show(Request $request, string $slug): View|RedirectResponse
    {
        $product = Product::query()
            ->public()
            ->with($this->pageData())
            ->where('slug', $slug)
            ->first();

        // Old or hand-typed URLs ("/products/Bamboo%20Steel%20Bottle", wrong case, spaces instead of hyphens) get a
        // permanent redirect to the product's real URL instead of a 404, so links shared before a slug was tidied
        // keep working. Query string (e.g. ?variant=) is kept.
        if (! $product) {
            $current = SlugHistory::target(Product::class, $slug, fn ($query) => $query->public()) ?? ProductUrls::findLoose($slug)?->slug;
            abort_unless($current !== null && $current !== $slug, 404);

            return SlugHistory::redirect($request, Product::class, $current);
        }

        // MariaDB finds "Bamboo-Diary" under "bamboo-diary": one page, one address.
        if ($product->slug !== $slug) {
            return SlugHistory::redirect($request, Product::class, $product->slug);
        }

        return $this->viewFor($request, $product);
    }

    /** Everything the page shows, loaded with a fixed number of queries. */
    private function pageData(): array
    {
        return [
            'category:id,name,slug',
            'taxRate',
            'specifications' => fn ($q) => $q->orderBy('sort_order'),
            'tags:id,name,slug',
            'variants' => fn ($q) => $q->where('status', 'active')->orderByDesc('is_default')->orderBy('sort_order'),
            'variants.images',
            'visibleMarketplacePrices',
            'reviews' => fn ($q) => $q->where('status', 'approved')->latest()->with('user:id,name'),
        ];
    }

    /** The page of a product, also for the admin preview of one that is not published. */
    public function viewFor(Request $request, Product $product): View
    {
        $product->loadMissing($this->pageData());

        // Already ordered is_default desc, sort_order asc — first() is the
        // variant to show initially, or null if the product has none (it
        // then renders as not purchasable rather than crashing/faking one).
        // ?variant=ID (cart / mini-cart links) preselects that variant, but
        // only when it is one of this product's own active variants.
        $defaultVariant = $product->variants->firstWhere('id', (int) $request->query('variant'))
            ?? $product->variants->first();

        $approvedReviews = $product->reviews;
        $reviewCount = $approvedReviews->count();
        // products.average_rating/review_count are not kept in sync by the
        // admin review-approval workflow (see ProductReviewController), so
        // this is computed live from approved reviews rather than trusted.
        $averageRating = $reviewCount > 0 ? round($approvedReviews->avg('rating'), 1) : 0.0;

        // Same presenter as every product card: price / MRP / % OFF per variant and the rating pill, both subject to
        // the admin display switches. The aggregates are set from the reviews already loaded (no extra query).
        $presenter = app(PricePresenter::class);
        $product->approved_review_count = $reviewCount;
        $product->approved_average_rating = $averageRating;
        $ratingSummary = $presenter->rating($product);
        $unratedText = ($reviewCount === 0 && app(StorefrontSettings::class)->showRating()) ? 'No reviews yet' : null;

        $ogImage = $defaultVariant?->images->firstWhere('is_primary', true)
            ?? $defaultVariant?->images->where('media_type', 'image')->sortBy('sort_order')->first();

        // The current user's own review for this product, regardless of its
        // status — used only to decide what the review form area shows
        // (the submit form, a pending/rejected note, or nothing to submit
        // since one already exists); never shown to anyone else, and never
        // mixed into $reviews above, which stays approved-only.
        $userReview = Auth::check()
            ? $product->reviews()->withTrashed()->where('user_id', Auth::id())->first()
            : null;

        // Marketplace comparison per variant (a variant-specific offer first, the product-level one as fallback).
        // Variants with nothing to compare are absent; the whole section is omitted when the collection is empty.
        $comparison = app(MarketplaceComparison::class);
        $comparePayloads = $product->variants
            ->mapWithKeys(fn ($variant) => [$variant->id => $comparison->payload($product, $variant, 'product_detail')])
            ->filter();

        return view('products.show', [
            'comparePayloads' => $comparePayloads,
            'defaultCompare' => $defaultVariant ? $comparePayloads->get($defaultVariant->id) : null,
            'product' => $product,
            'variants' => $product->variants,
            'defaultVariant' => $defaultVariant,
            'variantsPayload' => $this->variantsPayload($product->variants, $presenter),
            'pricing' => $defaultVariant ? $presenter->forVariant($defaultVariant) : null,
            'ratingSummary' => $ratingSummary,
            'unratedText' => $unratedText,
            'reviews' => $approvedReviews,
            'reviewCount' => $reviewCount,
            'averageRating' => $averageRating,
            'isWishlisted' => $this->wishlist->isWishlisted($product->id),
            'userReview' => $userReview,
            'canReview' => Auth::check() && app(ReviewEligibility::class)->canReview(Auth::id(), $product->id),
            'chosenProducts' => $chosen = $product->chosenProducts(),
            'relatedProducts' => $product->relatedProducts(exclude: $chosen->flatten()->pluck('id')->all()),
            'deliveryCheckAvailable' => app(NimbusPostService::class)->isConfigured(),
            'metaTitle' => $product->meta_title ?: $product->name,
            'metaDescription' => $product->meta_description ?: $product->short_description,
            'canonicalUrl' => ProductUrls::canonical($product),
            'ogImage' => $ogImage?->image,
            'ogImageAlt' => $product->name,
            'ogType' => 'product',
        ]);
    }

    /**
     * Every active variant's price/stock/media data, keyed by id, so the
     * storefront JS can rebuild the price block, stock label, and gallery
     * in place when a shopper switches variants — no page reload and no new
     * endpoint, since everything a variant switch needs is already on the
     * page.
     */
    private function variantsPayload($variants, PricePresenter $presenter): array
    {
        $compareAllowed = app(StorefrontSettings::class)->showComparisonPrice();

        return $variants->mapWithKeys(fn ($variant) => [
            $variant->id => [
                'id' => $variant->id,
                'label' => $variant->displayLabel(),
                'sku' => $variant->sku,
                'stock_quantity' => $variant->stock_quantity,
                'stock_label' => $variant->stockLabel(),
                'purchasable' => $variant->isPurchasable(),
                'tiers' => $variant->pricingTiers(),
                'headline_price' => $variant->headlinePrice(),
                'has_multiple_tiers' => $variant->hasMultipleTiers(),
                // Display-only comparison (MRP / % OFF) for the base quantity; null parts when there is none.
                'presentation' => $presenter->forVariant($variant),
                // Bulk-tier strikethroughs follow the same admin switch as the MRP (Settings → Storefront & Offers).
                'compare_allowed' => $compareAllowed,
                'media' => $variant->images->map(fn ($image) => [
                    'id' => $image->id,
                    // Videos have no sensible image fallback — only the
                    // image case is protected against a missing file.
                    'url' => $image->media_type === 'video'
                        ? Storage::url($image->image)
                        : storage_image_url($image->image, asset('images/placeholders/product.svg')),
                    'srcset' => $image->media_type === 'video' ? '' : ImageSizes::srcset($image->image),
                    'type' => $image->media_type,
                    'is_primary' => (bool) $image->is_primary,
                ])->values(),
            ],
        ])->all();
    }
}
