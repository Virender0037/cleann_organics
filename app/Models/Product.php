<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'category_id',
        'tax_rate_id',
        'name',
        'slug',
        'short_description',
        'description',
        'brand',
        'is_returnable',
        'return_days',
        'is_featured',
        'is_latest',
        'is_best_seller',
        'average_rating',
        'review_count',
        'view_count',
        'sort_order',
        'status',
        'meta_title',
        'meta_description',
        'meta_keywords',
        'canonical_url',
    ];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function taxRate()
    {
        return $this->belongsTo(TaxRate::class);
    }

    public function variants()
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function defaultVariant()
    {
        return $this->hasOne(ProductVariant::class)->where('is_default', true);
    }

    public function specifications()
    {
        return $this->hasMany(ProductSpecification::class);
    }

    public function tags()
    {
        return $this->belongsToMany(Tag::class, 'product_tag');
    }

    public function reviews()
    {
        return $this->hasMany(ProductReview::class);
    }

    public function wishlists()
    {
        return $this->hasMany(Wishlist::class);
    }

    /** All manually maintained marketplace prices (any status), in display order. Admin use. */
    public function marketplacePrices()
    {
        return $this->hasMany(ProductMarketplacePrice::class)->ordered();
    }

    /**
     * Storefront view of the same relation: only active, priced rows. Eager-load THIS
     * (`with('visibleMarketplacePrices')`) wherever the comparison UI is rendered.
     */
    public function visibleMarketplacePrices()
    {
        return $this->hasMany(ProductMarketplacePrice::class)->visible()->ordered();
    }

    /**
     * Products safe to expose on the storefront: active status and an
     * active parent category. Centralized here so no controller has to
     * remember both halves of the rule independently.
     */
    public function scopePublic($query)
    {
        return $query->where('status', 'active')
            ->whereHas('category', fn ($q) => $q->active());
    }

    /**
     * Other products a shopper might also want, derived from the existing
     * schema (same category and/or shared tags) rather than a dedicated
     * pivot table. Excludes this product and anything not publicly visible.
     *
     * Callers should eager-load `tags` beforehand if they already have it,
     * since this reads $this->tags directly; a single extra query here is
     * fine since related products are only computed once per detail page.
     */
    public function relatedProducts(int $limit = 8, array $exclude = [])
    {
        $tagIds = $this->tags->pluck('id');

        return static::query()
            ->public()
            ->where('id', '!=', $this->id)
            ->when($exclude, fn ($query) => $query->whereNotIn('id', $exclude))
            ->where(function ($query) use ($tagIds) {
                $query->where('category_id', $this->category_id);

                if ($tagIds->isNotEmpty()) {
                    $query->orWhereHas('tags', fn ($q) => $q->whereIn('tags.id', $tagIds));
                }
            })
            ->forCards()
            ->orderByDesc('is_featured')
            ->orderByDesc('sort_order')
            ->limit($limit)
            ->get();
    }

    /** Everything a product card shows, loaded with a fixed number of queries. */
    public function scopeForCards($query)
    {
        return $query->with([
            'category:id,name,slug',
            'variants' => fn ($q) => $q->where('status', 'active')->orderByDesc('is_default')->orderBy('sort_order'),
            'variants.images',
            'visibleMarketplacePrices',
        ])
            ->withCount(['reviews as approved_review_count' => fn ($q) => $q->where('status', 'approved')])
            ->withAvg(['reviews as approved_average_rating' => fn ($q) => $q->where('status', 'approved')], 'rating');
    }

    /**
     * Products staff chose for this page (Admin → Products → Related products), by list and in their order. Leaves out
     * hidden choices and products shoppers cannot open.
     *
     * @return Collection<string, EloquentCollection<int, Product>>
     */
    public function chosenProducts(): Collection
    {
        $relations = ProductRelation::where('product_id', $this->id)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        $products = $relations->isEmpty() ? collect() : static::query()->public()->whereKeyNot($this->id)->whereIn('id', $relations->pluck('related_product_id'))->forCards()->get()->keyBy('id');

        return $relations->groupBy('type')->map(fn ($group) => new EloquentCollection($group->map(fn ($relation) => $products->get($relation->related_product_id))->filter()->values()->all()));
    }

    /**
     * The image to show as this product's thumbnail (e.g. the admin product
     * list), or null if none exists anywhere. Never returns a video.
     *
     * Walks the product's active variants in priority order (default variant
     * first, then sort_order) and returns the first one's primary image, or
     * its first image by sort_order if it has no primary — falling through
     * to the next active variant if this one has no image at all.
     *
     * Expects `variants` (constrained to active, ordered is_default desc
     * then sort_order) and each variant's `images` to already be
     * eager-loaded by the caller; querying media type/order is done here in
     * PHP defensively (belt-and-braces against a caller that eager-loaded
     * images unconstrained) rather than assumed from the eager-load shape.
     */
    public function thumbnailImage(): ?ProductVariantImage
    {
        foreach ($this->variants as $variant) {
            if ($variant->status !== 'active') {
                continue;
            }

            $images = $variant->images->where('media_type', 'image');

            $image = $images->firstWhere('is_primary', true)
                ?? $images->sortBy('sort_order')->first();

            if ($image) {
                return $image;
            }
        }

        return null;
    }
}
