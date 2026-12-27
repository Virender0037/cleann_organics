<?php

namespace App\Services\Storefront;

use App\Models\Category;
use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/** Title, description and structured data of the homepage. The admin's own SEO text wins; otherwise only facts from the database are used. */
class HomeSeo
{
    public function __construct(private StorefrontSettings $settings) {}

    /** @return array{metaTitle: string, metaDescription: string, canonicalUrl: string, structuredData: list<array<string, mixed>>} */
    public function data(): array
    {
        $general = Setting::cached('general');
        $seo = Setting::cached('seo');
        $name = ($general['site_name'] ?? '') ?: 'Cleann Organics';
        $categories = Category::query()->active()->ordered()->limit(4)->pluck('name')->map(fn ($category) => trim($category))->all();
        $home = $this->canonical(route('home'));
        $list = $categories === [] ? '' : ': '.implode(', ', $categories);
        $logo = $general['logo'] ?? null;

        $organization = array_filter([
            '@context' => 'https://schema.org', '@type' => 'Organization', '@id' => $home.'#organization', 'name' => $name, 'url' => $home,
            'logo' => $logo && Storage::disk('public')->exists($logo) ? $this->canonical(url(Storage::url($logo))) : null,
            'sameAs' => array_values(array_filter([$this->settings->instagramUrl()])) ?: null,
        ]);

        return [
            'metaTitle' => ($seo['meta_title'] ?? '') ?: ($categories === [] ? $name : $name.' | '.implode(', ', array_slice($categories, 0, 2))),
            'metaDescription' => ($seo['meta_description'] ?? '') ?: "Shop online at {$name}{$list}. Free shipping on orders of ₹".$this->settings->formatMoney($this->settings->freeShippingThreshold()).' and above.',
            'canonicalUrl' => $home,
            'structuredData' => [$organization, [
                '@context' => 'https://schema.org', '@type' => 'WebSite', '@id' => $home.'#website', 'name' => $name, 'url' => $home, 'publisher' => ['@id' => $home.'#organization'],
                'potentialAction' => ['@type' => 'SearchAction', 'target' => ['@type' => 'EntryPoint', 'urlTemplate' => $this->canonical(route('shop')).'?search={search_term_string}'], 'query-input' => 'required name=search_term_string'],
            ]],
        ];
    }

    private function canonical(string $url): string
    {
        $host = config('app.canonical_host');

        return is_string($host) && $host !== '' ? preg_replace('#^https?://[^/]+#i', 'https://'.$host, $url) : $url;
    }
}
