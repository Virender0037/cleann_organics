<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <meta name="theme-color" content="#2c742f" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    @if ($noindex ?? false)
        <meta name="robots" content="noindex, nofollow" />
    @endif
    <title>{{ $metaTitle ?: ($generalSettings['site_name'] ?? 'Cleann Organics') }}</title>
    @if ($metaDescription)
        <meta name="description" content="{{ $metaDescription }}" />
    @endif
    @if ($canonicalUrl)
        <link rel="canonical" href="{{ $canonicalUrl }}" />
    @endif
    @php
        // Guarded with ?? rather than assumed-defined: this component has
        // no @props(), so a page that renders <x-layouts.app> without an
        // og-image (i.e. almost every page) still leaves $ogImage/$seoSettings
        // set here — either via app.blade.php's prop default or the
        // components.layouts.header view composer in AppServiceProvider.
        $ogImagePath = ($ogImage ?? null) ?: ($seoSettings['og_image'] ?? null);
        // A row can reference a path whose file was never uploaded (or was
        // deleted) — checked here rather than via storage_image_url() since
        // there's no sensible <meta> fallback to render; the tag is simply
        // omitted when the file is missing rather than pointing crawlers at
        // a 404.
        $ogImageExists = $ogImagePath && \Illuminate\Support\Facades\Storage::disk('public')->exists($ogImagePath);
        $faviconExists = ! empty($generalSettings['favicon']) && \Illuminate\Support\Facades\Storage::disk('public')->exists($generalSettings['favicon']);
    @endphp
    @php
        $siteName = $generalSettings['site_name'] ?? 'Cleann Organics';
        $shareTitle = $metaTitle ?: $siteName;
        $shareDescription = \Illuminate\Support\Str::limit(trim(strip_tags((string) ($metaDescription ?: ($seoSettings['meta_description'] ?? '')))), 300);
        $shareUrl = $canonicalUrl ?: url()->current();
        // Absolute https URL: share scrapers (Facebook, WhatsApp, Instagram, X) ignore relative og:image values.
        $shareImage = $ogImageExists ? \Illuminate\Support\Facades\Storage::url($ogImagePath) : null;
        if ($shareImage && ! preg_match('#^https?://#i', $shareImage)) {
            $shareImage = url($shareImage);
        }
        if ($shareImage && request()->isSecure()) {
            $shareImage = preg_replace('#^http://#i', 'https://', $shareImage);
        }
    @endphp
    <meta property="og:type" content="{{ in_array($ogType ?? 'website', ['website', 'product', 'article'], true) ? ($ogType ?? 'website') : 'website' }}" />
    <meta property="og:site_name" content="{{ $siteName }}" />
    <meta property="og:title" content="{{ $shareTitle }}" />
    <meta property="og:description" content="{{ $shareDescription }}" />
    <meta property="og:url" content="{{ $shareUrl }}" />
    <meta property="og:locale" content="en_IN" />
    @if ($shareImage)
        <meta property="og:image" content="{{ $shareImage }}" />
        <meta property="og:image:alt" content="{{ ($ogImageAlt ?? null) ?: $shareTitle }}" />
    @endif
    <meta name="twitter:card" content="{{ $shareImage ? 'summary_large_image' : 'summary' }}" />
    <meta name="twitter:title" content="{{ $shareTitle }}" />
    <meta name="twitter:description" content="{{ $shareDescription }}" />
    @if ($shareImage)
        <meta name="twitter:image" content="{{ $shareImage }}" />
        <meta name="twitter:image:alt" content="{{ ($ogImageAlt ?? null) ?: $shareTitle }}" />
    @endif
    @if ($faviconExists)
        <link rel="icon" type="image/png" href="{{ \Illuminate\Support\Facades\Storage::url($generalSettings['favicon']) }}" />
    @else
        <link rel="icon" type="image/png" href="{{ asset('images/favicon/favicon-16x16.png') }}" />
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" />
    <link rel="stylesheet" href="{{ asset('lib/css/swiper-bundle.min.css') }}" />
    <link rel="stylesheet" href="{{ asset('lib/css/bvselect.css') }}" />
    <link rel="stylesheet" href="{{ asset('lib/css/venobox.css') }}" />
    <link rel="stylesheet" href="{{ asset('lib/css/bootstrap.min.css') }}" />
    <link rel="stylesheet" href="{{ admin_asset('css/style.css') }}" />
    {{-- Design system layer: tokens and redesigned components. Must stay after style.css. --}}
    <link rel="stylesheet" href="{{ admin_asset('css/storefront.css') }}" />
</head>

@php
    $siteLabel = $generalSettings['site_name'] ?? 'Cleann Organics';
    $phone = $generalSettings['company_phone'] ?? '+91-9999667014';
    $storefront = app(\App\Services\Storefront\StorefrontSettings::class);
    $searchTerm = is_string(request('search')) ? request('search') : '';
    $isShopActive = request()->routeIs('shop', 'category.show', 'products.show');
    $isBlogActive = request()->routeIs('bloglist', 'singleblog');
    $navLinks = [
        ['Home', route('home'), request()->routeIs('home')],
        ['Shop', route('shop'), $isShopActive],
        ['Our Story', route('our-story'), request()->routeIs('our-story')],
        ['Our Mission', route('our-mission'), request()->routeIs('our-mission')],
        ['Blog', route('bloglist'), $isBlogActive],
        ['About Us', route('aboutus'), request()->routeIs('aboutus')],
        ['FAQ', route('faq'), request()->routeIs('faq')],
        ['Contact Us', route('contact'), request()->routeIs('contact')],
    ];
    $accountLinks = [
        ['Dashboard', route('user-dashboard'), 'grid', request()->routeIs('user-dashboard')],
        ['My Orders', route('order-history'), 'box', request()->routeIs('order-history', 'orders.show')],
        ['Wishlist', route('wishlist'), 'heart', request()->routeIs('wishlist')],
        ['Account Settings', route('account-setting'), 'settings', request()->routeIs('account-setting')],
    ];
@endphp
<body @class(['has-tabbar' => ! request()->routeIs('checkout', 'orders.pay', 'orders.manual-upi.pay', 'products.show'), 'has-buybar' => request()->routeIs('products.show')])>
@isset($previewLabel)
<p role="status" style="margin:0;padding:10px 16px;background:#1f2937;color:#fff;text-align:center;font-size:14px;line-height:1.4;">Preview of {{ $previewLabel }}. Only staff can see this page.</p>
@endisset
<a class="skip-link" href="#main-content">Skip to content</a>

{{-- Mini-cart drawer (opened by #cart-bag; re-rendered by cart.js after every change) --}}
<div class="shopping-cart" id="mini-cart" role="region" aria-label="Shopping cart" data-refresh-url="{{ route('cart.mini') }}">
    @include('components.frontend.cart-mini-contents', ['lines' => $cartLines, 'subtotal' => $cartSubtotal, 'itemCount' => $cartItemCount])
</div>

{{-- Mobile menu drawer. Outside <header> so the header's own stacking level cannot trap it under the backdrop. --}}
<div class="header__sidebar sf-drawer" id="mobile-menu" role="region" aria-label="Menu">
    <div class="sf-drawer__head">
        @auth
            <p class="sf-drawer__hello">Hello, <strong>{{ auth()->user()->name }}</strong></p>
        @else
            <p class="sf-drawer__hello"><strong>Menu</strong></p>
        @endauth
        <button type="button" class="header__cross sf-icon-btn" aria-label="Close menu"><x-frontend.icon name="close" /></button>
    </div>
    <div class="sf-drawer__body">
        @guest
            <div class="sf-drawer__auth">
                <a href="{{ route('sign-in') }}" class="button button--md">Sign in</a>
                <a href="{{ route('create-account') }}" class="button button--md button--outline">Create account</a>
            </div>
        @endguest
        <nav aria-label="Mobile">
            @if ($navCategories->isNotEmpty())
                <details class="sf-drawer__group" @if ($isShopActive) open @endif>
                    <summary>Shop by category <x-frontend.icon name="chevron-down" :size="18" /></summary>
                    <ul>
                        @foreach ($navCategories as $navCategory)
                            <li><a href="{{ route('category.show', $navCategory->slug) }}" @if (request()->routeIs('category.show') && request()->route('slug') === $navCategory->slug) aria-current="page" @endif>{{ $navCategory->name }}</a></li>
                        @endforeach
                    </ul>
                </details>
            @endif
            <ul class="sf-drawer__list">
                @foreach ($navLinks as [$label, $url, $active])
                    <li><a href="{{ $url }}" @if ($active) aria-current="page" @endif>{{ $label }}</a></li>
                @endforeach
            </ul>
            @auth
                <p class="sf-drawer__label">My account</p>
                <ul class="sf-drawer__list sf-drawer__list--icons">
                    @foreach ($accountLinks as [$label, $url, $icon, $active])
                        <li><a href="{{ $url }}" @if ($active) aria-current="page" @endif><x-frontend.icon :name="$icon" :size="18" />{{ $label }}</a></li>
                    @endforeach
                    <li><button type="submit" form="header-logout-form"><x-frontend.icon name="logout" :size="18" />Log out</button></li>
                </ul>
            @endauth
        </nav>
        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}" class="sf-drawer__phone"><x-frontend.icon name="phone" :size="18" />{{ $phone }}</a>
    </div>
</div>
@auth
    <form id="header-logout-form" method="POST" action="{{ route('logout') }}" hidden>
        @csrf
    </form>
@endauth

<div class="sf-topbar">
    <div class="container sf-topbar__in">
        <p><x-frontend.icon name="truck" :size="16" />Free shipping on orders of ₹{{ $storefront->formatMoney($storefront->freeShippingThreshold()) }} or more</p>
        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}" class="sf-topbar__phone"><x-frontend.icon name="phone" :size="15" />{{ $phone }}</a>
    </div>
</div>

<header class="sf-header">
    <div class="container sf-header__in">
        <button type="button" class="header__sidebar-btn sf-icon-btn" aria-label="Open menu" aria-controls="mobile-menu" aria-expanded="false"><x-frontend.icon name="menu" :size="24" /></button>
        <div class="header__brand">
            <a href="{{ route('home') }}" class="header__logo-link" aria-label="{{ $siteLabel }} — Home">
                <img class="header__logo" style="max-width:min(260px,100%);max-height:72px;" src="{{ \App\Support\SiteImages::headerLogoUrl($generalSettings) }}" {{ image_sizes(\App\Support\SiteImages::headerLogoPath($generalSettings), '260px') }}
                    alt="{{ $siteLabel }}">
            </a>
        </div>
        <x-frontend.search-box id="header-search-desktop" :value="$searchTerm" class="sf-search--desktop" />
        <div class="sf-header__actions">
            @guest
                <a href="{{ route('sign-in') }}" class="sf-action sf-action--account"><x-frontend.icon name="user" :size="24" /><span class="sf-action__text">Sign in</span></a>
            @else
                <div class="sf-menu" data-menu>
                    <button type="button" class="sf-action sf-action--account" data-menu-button aria-expanded="false" aria-controls="account-menu">
                        <x-frontend.icon name="user" :size="24" /><span class="sf-action__text">{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::before(auth()->user()->name, ' '), 12) }}</span><span class="visually-hidden">, account menu</span>
                    </button>
                    <ul class="sf-menu__panel sf-menu__panel--end" id="account-menu">
                        @foreach ($accountLinks as [$label, $url, $icon, $active])
                            <li><a href="{{ $url }}" @if ($active) aria-current="page" @endif><x-frontend.icon :name="$icon" :size="18" />{{ $label }}</a></li>
                        @endforeach
                        <li class="sf-menu__sep"><button type="submit" form="header-logout-form"><x-frontend.icon name="logout" :size="18" />Log out</button></li>
                    </ul>
                </div>
            @endguest
            <a class="fav sf-action sf-action--wishlist" href="{{ route('wishlist') }}" aria-label="Wishlist {{ $wishlistCount }} {{ $wishlistCount === 1 ? 'item' : 'items' }}">
                <x-frontend.icon name="heart" :size="24" />
                <span class="sf-action__text">Wishlist</span>
                <span class="sf-count" data-wishlist-count id="wishlist-count">{{ $wishlistCount }}</span>
            </a>
            <div id="cart-bag" class="sf-action-wrap">
                <button type="button" class="cart-bag sf-action">
                    <span class="visually-hidden">Open shopping cart,</span>
                    <x-frontend.icon name="bag" :size="24" />
                    <span class="sf-count" data-cart-count id="mini-cart-count">{{ $cartItemCount }}</span> <span class="visually-hidden">products,</span>
                    <span class="sf-action__text" id="mini-cart-subtotal">₹{{ number_format($cartSubtotal, 2) }}</span>
                </button>
            </div>
        </div>
    </div>
</header>

<div class="sf-search-row">
    <div class="container"><x-frontend.search-box id="header-search-mobile" :value="$searchTerm" /></div>
</div>

<nav class="sf-nav" aria-label="Main">
    <div class="container sf-nav__in">
        @if ($navCategories->isNotEmpty())
            <div class="sf-menu sf-menu--hover" data-menu>
                <button type="button" class="sf-nav__cats" data-menu-button aria-expanded="false" aria-controls="category-menu"><x-frontend.icon name="grid" :size="18" />Shop by category<x-frontend.icon name="chevron-down" :size="16" /></button>
                <ul class="sf-menu__panel sf-menu__panel--cats" id="category-menu">
                    @foreach ($navCategories as $navCategory)
                        <li><a href="{{ route('category.show', $navCategory->slug) }}">{{ $navCategory->name }}</a></li>
                    @endforeach
                    <li class="sf-menu__sep"><a href="{{ route('shop') }}">View all products</a></li>
                </ul>
            </div>
        @endif
        <ul class="sf-nav__links">
            @foreach ($navLinks as [$label, $url, $active])
                <li><a href="{{ $url }}" @if ($active) aria-current="page" @endif>{{ $label }}</a></li>
            @endforeach
        </ul>
    </div>
</nav>
@include('components.frontend.flash-messages')
