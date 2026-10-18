<?php

namespace App\Services\Storefront;

use App\Models\Product;
use App\Models\ProductVariant;

/**
 * The one place that decides what price, comparison price (MRP) and "% OFF" a shopper sees — used by product cards,
 * the product page (server render and the variant-switch JSON), the Shop sidebar's Sale Products and the homepage
 * deals, so the numbers can never differ between them.
 *
 * Display only. The selling price (ProductVariant::pricingTiers()) is what cart, checkout and payments charge; nothing
 * here is ever used to charge. A comparison is shown only when it is genuine: an enabled variant MRP above the selling
 * price, or (older data) two tiers priced differently for the same quantity. Marketplace prices are never used here.
 *
 * @phpstan-type Presentation array{price: float, compare: ?float, percent: ?int, from: bool}
 */
class PricePresenter
{
    public function __construct(private readonly StorefrontSettings $settings) {}

    /**
     * One variant: what a shopper pays buying the smallest quantity, plus the comparison when there is a real one.
     * `from` = cheaper bulk tiers exist. Null when the variant has no valid price.
     *
     * @return Presentation|null
     */
    public function forVariant(ProductVariant $variant): ?array
    {
        $tier = $variant->headlineTier();

        if ($tier === null) {
            return null;
        }

        $price = (float) $tier['price'];
        $compare = null;

        if ($variant->mrp_enabled && $variant->mrp !== null && (float) $variant->mrp > $price) {
            $compare = (float) $variant->mrp;
        } elseif ($tier['compare_price'] !== null && (float) $tier['compare_price'] > $price) {
            $compare = (float) $tier['compare_price'];
        }

        $percent = $compare !== null ? self::discountPercent($price, $compare) : null;

        // A difference that rounds to 0% is not worth a strikethrough; and the admin switch hides comparisons entirely.
        if ($percent === 0 || ! $this->settings->showComparisonPrice()) {
            $compare = $percent = null;
        }

        return ['price' => $price, 'compare' => $compare, 'percent' => $percent, 'from' => $variant->hasMultipleTiers()];
    }

    /**
     * A product card / listing: the cheapest active variant's presentation, marked `from` whenever the product has
     * more than one price (other sizes or bulk tiers). Matches the Shop's price filter and sort, which use the same
     * cheapest smallest-quantity price. Expects `variants` eager-loaded and scoped to active (every listing does).
     *
     * @return Presentation|null
     */
    public function forProduct(Product $product): ?array
    {
        $blocks = $product->variants
            ->map(fn (ProductVariant $variant) => $this->forVariant($variant))
            ->filter()
            ->values();

        if ($blocks->isEmpty()) {
            return null;
        }

        $cheapest = $blocks->sortBy('price')->first();
        $cheapest['from'] = $cheapest['from'] || $blocks->pluck('price')->unique()->count() > 1;

        return $cheapest;
    }

    /**
     * ((comparison − selling) ÷ comparison) × 100, rounded half up to a whole percent: ₹189 vs ₹399 = 52.63 → 53.
     */
    public static function discountPercent(float $price, float $compare): int
    {
        if ($compare <= 0 || $price >= $compare) {
            return 0;
        }

        return (int) round((($compare - $price) / $compare) * 100, 0, PHP_ROUND_HALF_UP);
    }

    /**
     * Rating display for a product, from approved customer reviews only (the `approved_average_rating` /
     * `approved_review_count` aggregates every listing already selects — no extra query per card). Every written
     * review carries a star rating, so ratings and written reviews are the same count. Null when nothing is shown.
     *
     * @return array{average: ?float, count: ?int}|null
     */
    public function rating(Product $product): ?array
    {
        $count = (int) ($product->approved_review_count ?? 0);

        if ($count === 0) {
            return null; // unrated: never shown as 0 stars
        }

        $showAverage = $this->settings->showRating();
        $showCount = $this->settings->showRatingCount();

        if (! $showAverage && ! $showCount) {
            return null;
        }

        return [
            'average' => $showAverage ? round((float) $product->approved_average_rating, 1) : null,
            'count' => $showCount ? $count : null,
        ];
    }
}
