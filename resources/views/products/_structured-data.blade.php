{{--
    schema.org Product for search engines. Only facts shown on this page: name, description, image, SKU, brand,
    the default variant's real selling price and stock, and an AggregateRating ONLY when there are approved customer
    reviews and ratings are shown on the site (never seeded, demo or pending reviews). JSON is encoded with
    JSON_HEX_TAG so product text can never close the <script> element.
--}}
@php
    $ldImage = $ogImage && \Illuminate\Support\Facades\Storage::disk('public')->exists($ogImage)
        ? \Illuminate\Support\Facades\Storage::url($ogImage)
        : null;
    if ($ldImage && ! preg_match('#^https?://#i', $ldImage)) {
        $ldImage = url($ldImage);
    }
    $ldDescription = trim(strip_tags((string) ($product->short_description ?: $metaDescription)));
    $ld = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => $product->name,
        'description' => $ldDescription !== '' ? \Illuminate\Support\Str::limit($ldDescription, 500) : null,
        'image' => $ldImage ? [$ldImage] : null,
        'sku' => $defaultVariant?->sku ?: null,
        'brand' => $product->brand ? ['@type' => 'Brand', 'name' => $product->brand] : null,
        'url' => $canonicalUrl,
    ], fn ($value) => $value !== null);
    if ($defaultVariant && $pricing) {
        $ld['offers'] = [
            '@type' => 'Offer',
            'url' => $canonicalUrl,
            'priceCurrency' => 'INR',
            'price' => number_format((float) $pricing['price'], 2, '.', ''),
            'availability' => $defaultVariant->isPurchasable() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            'itemCondition' => 'https://schema.org/NewCondition',
        ];
    }
    if ($reviewCount > 0 && app(\App\Services\Storefront\StorefrontSettings::class)->showRating()) {
        $ld['aggregateRating'] = [
            '@type' => 'AggregateRating',
            'ratingValue' => (string) $averageRating,
            'reviewCount' => $reviewCount,
            'bestRating' => '5',
            'worstRating' => '1',
        ];
    }
@endphp
<script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
