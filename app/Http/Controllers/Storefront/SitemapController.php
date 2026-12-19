<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Blog;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/**
 * /sitemap.xml: public storefront URLs only (home, shop, active categories, public products, published blog posts,
 * active CMS pages). Never account, cart, checkout, order, payment, admin or redirect-only URLs. Cached 1 hour.
 */
class SitemapController extends Controller
{
    /** CMS page slugs that only redirect to their dedicated routes. */
    private const REDIRECTING_PAGE_SLUGS = ['contact-us', 'about-us'];

    public function __invoke(): Response
    {
        $xml = Cache::remember('sitemap.xml', now()->addHour(), fn () => view('seo.sitemap', [
            'urls' => $this->urls(),
        ])->render());

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }

    /** @return list<array{loc: string, lastmod: ?string}> */
    private function urls(): array
    {
        $urls = [];
        $add = function (string $url, $updatedAt = null) use (&$urls) {
            $urls[] = ['loc' => $url, 'lastmod' => $updatedAt?->toAtomString()];
        };

        foreach (['home', 'shop', 'aboutus', 'contact', 'faq', 'bloglist'] as $route) {
            $add(route($route));
        }

        Category::query()->active()->orderBy('id')->get(['id', 'slug', 'updated_at'])
            ->each(fn ($category) => $add(route('category.show', $category->slug), $category->updated_at));

        Product::query()->public()->orderBy('id')->get(['id', 'slug', 'category_id', 'updated_at'])
            ->each(fn ($product) => $add(route('products.show', $product->slug), $product->updated_at));

        Blog::query()->published()->orderBy('id')->get(['id', 'slug', 'updated_at'])
            ->each(fn ($blog) => $add(route('singleblog', $blog->slug), $blog->updated_at));

        Page::query()->where('status', 'active')->whereNotIn('slug', self::REDIRECTING_PAGE_SLUGS)->orderBy('id')
            ->get(['id', 'slug', 'updated_at'])
            ->each(fn ($page) => $add($this->pageUrl($page->slug), $page->updated_at));

        return array_map(fn ($url) => ['loc' => $this->onCanonicalHost($url['loc'])] + $url, $urls);
    }

    /** /privacy-policy and the other managed pages live at the root; their /page/{slug} address only redirects. */
    private function pageUrl(string $slug): string
    {
        $managed = Route::getRoutes()->getByName($slug);

        return ($managed?->defaults['slug'] ?? null) === $slug ? route($slug) : route('page.show', $slug);
    }

    /** Sitemap URLs must be on the one canonical host (www and non-www are different sites to crawlers). */
    private function onCanonicalHost(string $url): string
    {
        $host = config('app.canonical_host');

        if (! is_string($host) || $host === '') {
            return $url;
        }

        return preg_replace('#^https?://[^/]+#i', 'https://'.$host, $url);
    }
}
