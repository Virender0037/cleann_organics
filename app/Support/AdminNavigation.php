<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/**
 * The admin menu, in one place: the sidebar, the active state and the search
 * page's "go to" results all read it. `match` lists route-name patterns that
 * belong to an item, so its edit and create screens keep it highlighted.
 */
class AdminNavigation
{
    /** @return list<array{label: string, icon: string, items: list<array<string, mixed>>}> */
    public static function groups(): array
    {
        $groups = [
            ['Catalog', 'ph-package', [
                ['Products', 'admin.catalog.products.index'],
                ['Variants', 'admin.catalog.variants.index'],
                ['Categories', 'admin.catalog.categories.index'],
                ['Tags', 'admin.catalog.tags.index'],
                ['Reviews', 'admin.catalog.reviews.index'],
                ['Tax rates', 'admin.catalog.tax-rates.index'],
            ]],
            ['Inventory', 'ph-stack', [
                ['Stock levels', 'admin.inventory.stock-levels.index'],
                ['Low stock', 'admin.inventory.low-stock.index'],
                ['Out of stock', 'admin.inventory.out-of-stock.index'],
            ]],
            ['Sales', 'ph-shopping-cart', [
                ['Orders', 'admin.sales.orders.index'],
                ['Payments', 'admin.sales.payments.index'],
                ['Coupons', 'admin.sales.coupons.index'],
                ['Returns', 'admin.sales.returns.index'],
            ]],
            ['Customers', 'ph-users-three', [
                ['All customers', 'admin.customers.index'],
            ]],
            ['Shipping', 'ph-truck', [
                ['Zones', 'admin.shipping.zones.index'],
                ['Rates', 'admin.shipping.rates.index'],
                ['Methods', 'admin.shipping.methods.index'],
            ]],
            ['Appearance', 'ph-paint-brush', [
                ['Homepage & offers', 'admin.settings.storefront.index'],
                ['Logos & store details', 'admin.settings.general.index'],
                ['Hero slides', 'admin.cms.banners.index', ['section' => 'hero']],
                ['Benefits strip', 'admin.cms.banners.index', ['section' => 'benefit']],
                ['Shop promo banner', 'admin.cms.banners.index', ['section' => 'shop_promo']],
                ['Reels', 'admin.cms.reels.index'],
                ['Testimonials', 'admin.cms.testimonials.index'],
            ]],
            ['Content', 'ph-note-pencil', [
                ['Pages', 'admin.cms.pages.index'],
                ['Blog posts', 'admin.cms.blogs.index'],
                ['Blog categories', 'admin.cms.blog-categories.index'],
                ['Blog tags', 'admin.cms.blog-tags.index'],
                ['FAQs', 'admin.cms.faqs.index'],
                ['Team members', 'admin.cms.team-members.index'],
                ['Contact messages', 'admin.cms.contact-messages.index'],
            ]],
            ['Reports', 'ph-chart-bar', [
                ['Sales', 'admin.reports.sales.index'],
                ['Orders', 'admin.reports.orders.index'],
                ['Products', 'admin.reports.products.index'],
                ['Categories', 'admin.reports.categories.index'],
                ['Customers', 'admin.reports.customers.index'],
                ['Inventory', 'admin.reports.inventory.index'],
                ['Payments', 'admin.reports.payments.index'],
                ['Shipments', 'admin.reports.shipments.index'],
                ['Coupons', 'admin.reports.coupons.index'],
                ['Returns', 'admin.reports.returns.index'],
            ]],
            ['Settings', 'ph-gear-six', [
                ['Integrations', 'admin.settings.integrations.index'],
                ['Payment methods', 'admin.settings.payment.index'],
                ['Razorpay', 'admin.settings.payment-gateway.razorpay'],
                ['Google Sign-In', 'admin.settings.authentication.google'],
                ['SEO', 'admin.settings.seo.index'],
                ['Email', 'admin.settings.email.index'],
                ['Admin users', 'admin.administration.users.index'],
                ['Roles', 'admin.administration.roles.index', [], 'Not in use'],
                ['Permissions', 'admin.administration.permissions.index', [], 'Not in use'],
            ]],
        ];

        return collect($groups)->map(function (array $group) {
            $items = collect($group[2])
                ->filter(fn (array $item) => Route::has($item[1]))
                ->map(fn (array $item) => [
                    'label' => $item[0],
                    'url' => route($item[1], $item[2] ?? []),
                    'active' => self::isActive($item[1], $item[2] ?? []),
                    'tag' => $item[3] ?? null,
                ])->values()->all();

            return [
                'label' => $group[0],
                'icon' => $group[1],
                'items' => $items,
                'active' => collect($items)->contains('active', true),
            ];
        })->all();
    }

    private static function isActive(string $route, array $query): bool
    {
        $pattern = str_ends_with($route, '.index') ? substr($route, 0, -6).'.*' : $route.'*';

        if (! request()->routeIs($pattern)) {
            return false;
        }

        // Hero slides, Benefits strip and the promo banner share one route and differ by section.
        $section = $query['section'] ?? null;
        $banner = request()->route('banner');

        return $section === null
            || $section === (request()->query('section') ?: (is_object($banner) ? $banner->section : 'hero'));
    }
}
