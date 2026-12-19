<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Str;

/**
 * Product page URLs: the canonical link crawlers and share previews use, and the lookup for old/untidy slugs.
 *
 * Why it exists (2026-12 audit): products.canonical_url is free text typed in admin, and on production three
 * products declared canonical/og:url pointing at slugs that do not exist (404). Instagram, Facebook and WhatsApp
 * follow og:url, so the shared link previewed a dead page. A canonical is now only honoured when it points at a
 * live public product page on this site; otherwise the product's own URL is used.
 */
class ProductUrls
{
    /** "Bamboo Steel Bottle" → "bamboo-steel-bottle": lowercase, hyphenated, URL-safe. */
    public static function normalizeSlug(?string $value): string
    {
        return Str::slug((string) $value);
    }

    public static function isTidySlug(?string $slug): bool
    {
        return is_string($slug) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1;
    }

    /** The product's own absolute URL. */
    public static function own(Product $product): string
    {
        return route('products.show', $product->slug);
    }

    /**
     * The admin canonical if it is an http(s) URL on one of our hosts whose path is a live public product page,
     * else the product's own URL. Never a 404, never another site.
     */
    public static function canonical(Product $product): string
    {
        $candidate = trim((string) $product->canonical_url);

        if ($candidate !== '' && ($slug = self::productSlugFromUrl($candidate)) !== null) {
            if ($slug === $product->slug) {
                return self::own($product);
            }

            $target = Product::query()->public()->where('slug', $slug)->value('slug');

            if ($target !== null) {
                return route('products.show', $target);
            }
        }

        return self::own($product);
    }

    /**
     * A public product whose stored slug matches the requested one loosely (case, spaces vs hyphens, encoding),
     * used to 301 old or hand-typed URLs to the real one. Works the same on MariaDB and SQLite.
     */
    public static function findLoose(string $requested): ?Product
    {
        $normalized = self::normalizeSlug($requested);

        if ($normalized === '') {
            return null;
        }

        return Product::query()
            ->public()
            ->where(function ($query) use ($normalized) {
                $query->where('slug', $normalized)
                    ->orWhereRaw("LOWER(REPLACE(TRIM(slug), ' ', '-')) = ?", [$normalized]);
            })
            ->orderBy('id')
            ->first(['id', 'slug']);
    }

    /** "/products/{slug}" on an allowed host → the decoded slug; anything else → null. */
    private static function productSlugFromUrl(string $url): ?string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($host === '' || ! in_array(preg_replace('/^www\./', '', $host), self::allowedHosts(), true)) {
            return null;
        }

        $basePath = rtrim((string) parse_url(url('/'), PHP_URL_PATH), '/');
        $path = (string) ($parts['path'] ?? '');

        if (! preg_match('#^'.preg_quote($basePath, '#').'/products/([^/]+)/?$#', $path, $m)) {
            return null;
        }

        return rawurldecode($m[1]);
    }

    /** @return list<string> */
    private static function allowedHosts(): array
    {
        $hosts = [
            parse_url((string) config('app.url'), PHP_URL_HOST),
            config('app.canonical_host'),
            request()->getHost(),
        ];

        return array_values(array_unique(array_filter(array_map(
            fn ($host) => is_string($host) && $host !== '' ? preg_replace('/^www\./', '', strtolower($host)) : null,
            $hosts,
        ))));
    }
}
