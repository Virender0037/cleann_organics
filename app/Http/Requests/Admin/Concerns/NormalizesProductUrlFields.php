<?php

namespace App\Http\Requests\Admin\Concerns;

use App\Support\ProductUrls;

/**
 * Product slug and canonical input, shared by StoreProductRequest and UpdateProductRequest.
 *
 * A typed slug is turned into a URL-safe one ("Bamboo Steel Bottle" → "bamboo-steel-bottle") before the unique
 * check, so new products can no longer get slugs with spaces or capitals. An existing product whose stored slug is
 * resubmitted unchanged keeps it (its URL does not move just because the product was edited); tidying old slugs is
 * done deliberately with `php artisan products:normalize-slugs`, and old URLs then 301 to the new ones.
 */
trait NormalizesProductUrlFields
{
    protected function prepareForValidation(): void
    {
        $slug = $this->input('slug');

        if (is_string($slug) && trim($slug) !== '') {
            $current = $this->route('product')?->slug;

            if ($current === null || $slug !== $current) {
                $this->merge(['slug' => ProductUrls::normalizeSlug($slug) ?: $slug]);
            }
        }

        $canonical = $this->input('canonical_url');

        if (is_string($canonical)) {
            $this->merge(['canonical_url' => trim($canonical) === '' ? null : trim($canonical)]);
        }
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'canonical_url.url' => 'The canonical URL must be a full http(s) address, e.g. https://cleannorganics.com/products/your-product. Leave it blank to use this product\'s own page.',
        ];
    }
}
