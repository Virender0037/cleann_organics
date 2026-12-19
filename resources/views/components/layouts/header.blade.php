<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta http-equiv="X-UA-Compatible" content="ie=edge" />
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
    <link rel="stylesheet" href="{{ asset('lib/css/swiper-bundle.min.css') }}" />
    <link rel="stylesheet" href="{{ asset('lib/css/bvselect.css') }}" />
    <link rel="stylesheet" href="{{ asset('lib/css/venobox.css') }}" />
    <link rel="stylesheet" href="{{ asset('lib/css/bootstrap.min.css') }}" />
    <link rel="stylesheet" href="{{ admin_asset('css/style.css') }}" />
</head>

<body>
@include('components.frontend.flash-messages')
<div class="loader">
<div class="loader-icon">
<img src="{{ asset('images/loader.gif')}}" alt="loader" />
</div>
</div>
<!-- Shopping Cart sidebar  start  -->
<div class="shopping-cart" id="mini-cart" data-refresh-url="{{ route('cart.mini') }}">
    @include('components.frontend.cart-mini-contents', ['lines' => $cartLines, 'subtotal' => $cartSubtotal, 'itemCount' => $cartItemCount])
</div>
<!-- Shopping Cart sidebar  end -->

<!-- Header Section start -->
<header class="header header--one">
<div class="header__top">
<div class="container">
<div class="header__top-content">
    <div class="header__top-left">
        <p class="font-body--sm">
            <span>
                <svg width="17" height="20" viewBox="0 0 17 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path
                        d="M16 8.36364C16 14.0909 8.5 19 8.5 19C8.5 19 1 14.0909 1 8.36364C1 6.41068 1.79018 4.53771 3.1967 3.15676C4.60322 1.77581 6.51088 1 8.5 1C10.4891 1 12.3968 1.77581 13.8033 3.15676C15.2098 4.53771 16 6.41068 16 8.36364Z"
                        stroke="currentColor"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                    <path
                        d="M8.5 10.8182C9.88071 10.8182 11 9.71925 11 8.36364C11 7.00803 9.88071 5.90909 8.5 5.90909C7.11929 5.90909 6 7.00803 6 8.36364C6 9.71925 7.11929 10.8182 8.5 10.8182Z"
                        stroke="currentColor"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                </svg>
            </span>
            Store Location: {{ $generalSettings['company_address'] ?? 'Warehouse : L-3, South West Delhi, 110059' }}
        </p>
    </div>
    <div class="header__top-right">
        <!-- <div class="header__dropdown">
            <select id="selectbox1" class="header__dropdown-menu">
                <option value="pt_1">Eng</option>
                <option value="en_2">Bng</option>

                <option value="ch_4">cn</option>
                <option value="5">Urdu</option>
            </select>
            <select id="selectbox2" class="header__dropdown-menu">
                <option value="pt_1">USD</option>
                <option value="en_2">Tk</option>

                <option value="ch_4">yan</option>
                <option value="5">rup</option>
            </select>
        </div> -->
        <div class="header__in">
            @guest
                <a href="{{ route('sign-in') }}">Sign in </a>
                <span>/</span>
                <a href="{{ route('create-account') }}">Sign up</a>
            @else
                <div class="header__account">
                    <a href="{{ route('user-dashboard') }}" class="header__account-trigger">
                        {{ auth()->user()->name }}
                        <span class="drop-icon">
                            <svg width="12" height="12" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M3.33332 5.66667L7.99999 10.3333L12.6667 5.66667" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </span>
                    </a>
                    <ul class="header__account-menu">
                        <li><a href="{{ route('user-dashboard') }}">Dashboard</a></li>
                        <li><a href="{{ route('order-history') }}">Order History</a></li>
                        <li><a href="{{ route('wishlist') }}">Wishlist</a></li>
                        <li><a href="{{ route('account-setting') }}">Account Settings</a></li>
                        <li>
                            <a href="{{ route('logout') }}" onclick="event.preventDefault(); document.getElementById('header-logout-form').submit();">Log out</a>
                        </li>
                    </ul>
                </div>
                <form id="header-logout-form" method="POST" action="{{ route('logout') }}" style="display:none;">
                    @csrf
                </form>
            @endguest
        </div>
    </div>
</div>
</div>
</div>
<div class="header__center">
<div class="container">
<div class="header__center-content">
    <div class="header__brand">
        <button class="header__sidebar-btn" aria-label="Open menu">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M3 12H21" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M3 6H21" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M3 18H15" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </button>
        <a href="{{ route('home') }}" class="header__logo-link" aria-label="{{ $generalSettings['site_name'] ?? 'Cleann Organics' }} — Home">
            <img class="header__logo" style="max-width:min(260px,100%);max-height:72px;" src="{{ \App\Support\SiteImages::headerLogoUrl($generalSettings) }}"
                alt="{{ $generalSettings['site_name'] ?? 'Cleann Organics' }}">
        </a>
    </div>
    <form action="{{ route('shop') }}" method="GET">
        <div class="header__input-form">
            <label for="header-search-desktop" class="visually-hidden">Search products</label>
            <input type="text" id="header-search-desktop" name="search" value="{{ is_string(request('search')) ? request('search') : '' }}" placeholder="Search" />
            <span class="search-icon">
                <svg width="20" height="21" viewBox="0 0 20 21" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path
                        d="M9.16667 16.3333C12.8486 16.3333 15.8333 13.3486 15.8333 9.66667C15.8333 5.98477 12.8486 3 9.16667 3C5.48477 3 2.5 5.98477 2.5 9.66667C2.5 13.3486 5.48477 16.3333 9.16667 16.3333Z"
                        stroke="currentColor"
                        stroke-width="1.5"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                    <path d="M17.4999 18L13.8749 14.375" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </span>
            <button type="submit" class="search-btn button button--md">
                Search
            </button>
        </div>
    </form>
    <div class="header__cart">
        <div class="header__cart-item">
            <a class="fav" href="{{ route('wishlist') }}" aria-label="Wishlist ({{ $wishlistCount }} {{ $wishlistCount === 1 ? 'item' : 'items' }})">
                <svg width="25" height="23" viewBox="0 0 20 18" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                    <path d="M9.9996 16.5451C-6.66672 7.3333 4.99993 -2.6667 9.9996 3.65668C14.9999 -2.6667 26.6666 7.3333 9.9996 16.5451Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                <span class="item-number" id="wishlist-count">{{ $wishlistCount }}</span>
            </a>
        </div>
        <div class="header__cart-item">
            <div class="header__cart-item-content" id="cart-bag">
                <button class="cart-bag" aria-label="Open shopping cart">
                    <svg width="34" height="35" viewBox="0 0 34 35" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path
                            d="M11.3333 14.6667H7.08333L4.25 30.25H29.75L26.9167 14.6667H22.6667M11.3333 14.6667V10.4167C11.3333 7.28705 13.8704 4.75 17 4.75V4.75C20.1296 4.75 22.6667 7.28705 22.6667 10.4167V14.6667M11.3333 14.6667H22.6667M11.3333 14.6667V18.9167M22.6667 14.6667V18.9167"
                            stroke="currentColor"
                            stroke-width="1.5"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        />
                    </svg>
                    <span class="item-number" id="mini-cart-count">{{ $cartItemCount }}</span>
                </button>
                <div class="header__cart-item-content-info">
                    <h5>Shopping cart:</h5>
                    <span class="price" id="mini-cart-subtotal">₹{{ number_format($cartSubtotal, 2) }}</span>
                </div>
            </div>
        </div>
    </div>
</div>
</div>
</div>
@php
    $isOurStory = request()->routeIs('our-story');
    $isOurMission = request()->routeIs('our-mission');
    $isFaqActive = request()->routeIs('faq');
    $isPagesActive = $isOurStory || $isOurMission || $isFaqActive;
    $isBlogActive = request()->routeIs('bloglist') || request()->routeIs('singleblog');
@endphp
<div class="header__bottom">
<div class="container">
<div class="header__bottom-content">
    <ul class="header__navigation-menu">
        <!-- Home -->
        <li class="header__navigation-menu-link {{ request()->routeIs('home') ? 'active' : '' }}">
            <a href="{{ route('home') }}">Home </a>
        </li>
        <!-- Shop -->
        <li class="header__navigation-menu-link {{ request()->routeIs('shop', 'category.show', 'products.show') ? 'active' : '' }}">
            <a href="{{ route('shop') }}">
                Shop
            </a>
        </li>
        <!-- Pages -->
        <li class="header__navigation-menu-link {{ $isPagesActive ? 'active' : '' }}">
            <a href="#">
                Pages
                <span class="drop-icon">
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M3.33332 5.66667L7.99999 10.3333L12.6667 5.66667" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </span>
            </a>
            <ul class="header__navigation-drop-menu">
                <li class="header__navigation-drop-menu-link {{ $isOurStory ? 'active' : '' }}">
                    <a href="{{ route('our-story') }}">Our Story</a>
                </li>
                <li class="header__navigation-drop-menu-link {{ $isOurMission ? 'active' : '' }}">
                    <a href="{{ route('our-mission') }}">Our Mission</a>
                </li>
                <li class="header__navigation-drop-menu-link {{ $isFaqActive ? 'active' : '' }}">
                    <a href="{{ route('faq') }}">FAQ</a>
                </li>
            </ul>
        </li>
        <!-- Blog -->
        <li class="header__navigation-menu-link {{ $isBlogActive ? 'active' : '' }}">
            <a href="{{ route('bloglist') }}">Blog</a>
        </li>
        <li class="header__navigation-menu-link {{ request()->routeIs('aboutus') ? 'active' : '' }}">
            <a href="{{ route('aboutus') }}">About Us </a>
        </li>
        <li class="header__navigation-menu-link {{ request()->routeIs('contact') ? 'active' : '' }}">
            <a href="{{ route('contact') }}">Contact Us</a>
        </li>
    </ul>

    <a href="tel:{{ $generalSettings['company_phone'] ?? '+91-9999667014' }}" class="header__telephone-number">
        <span>
            <svg width="23" height="23" viewBox="0 0 23 23" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M14.4359 2.375C15.9193 2.77396 17.2718 3.55567 18.358 4.64184C19.4441 5.72801 20.2258 7.08051 20.6248 8.56388" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                <path
                    d="M13.5306 5.75687C14.4205 5.99625 15.2318 6.46521 15.8833 7.11678C16.5349 7.76835 17.0039 8.57967 17.2433 9.46949"
                    stroke="white"
                    stroke-width="1.5"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
                <path
                    d="M7.115 11.6517C8.02238 13.5074 9.5263 15.0049 11.3859 15.9042C11.522 15.9688 11.6727 15.9966 11.8229 15.9851C11.9731 15.9736 12.1178 15.9231 12.2425 15.8386L14.9812 14.0134C15.1022 13.9326 15.2414 13.8833 15.3862 13.8698C15.5311 13.8564 15.677 13.8793 15.8107 13.9364L20.9339 16.1326C21.1079 16.2065 21.2532 16.335 21.3479 16.4987C21.4426 16.6623 21.4815 16.8523 21.4589 17.04C21.2967 18.307 20.6784 19.4714 19.7196 20.3154C18.7608 21.1593 17.5273 21.6249 16.25 21.625C12.3049 21.625 8.52139 20.0578 5.73179 17.2682C2.94218 14.4786 1.375 10.6951 1.375 6.75C1.37512 5.47279 1.84074 4.23941 2.68471 3.28077C3.52867 2.32213 4.6931 1.70396 5.96 1.542C6.14771 1.51936 6.33769 1.55832 6.50134 1.653C6.66499 1.74769 6.79345 1.89298 6.86738 2.067L9.06537 7.1945C9.1219 7.32698 9.14485 7.47137 9.13218 7.61485C9.11951 7.75833 9.07162 7.89647 8.99275 8.017L7.17275 10.7977C7.09015 10.923 7.04141 11.0675 7.03129 11.2171C7.02117 11.3668 7.05001 11.5165 7.115 11.6517V11.6517Z"
                    stroke="white"
                    stroke-width="1.5"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </svg>

            {{ $generalSettings['company_phone'] ?? '+91-9999667014' }}
        </span>
    </a>
</div>
</div>
</div>
<div class="header__sidebar">
<button class="header__cross" aria-label="Close menu">
<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
    <path d="M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
    <path d="M6 6L18 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
</svg>
</button>
<div class="header__mobile-sidebar">
<div class="header__mobile-top">
    <form action="{{ route('shop') }}" method="GET">
        <div class="header__mobile-input">
            <label for="header-search-mobile" class="visually-hidden">Search products</label>
            <input type="text" id="header-search-mobile" name="search" value="{{ is_string(request('search')) ? request('search') : '' }}" placeholder="Search" />
            <button class="search-btn" aria-label="Search">
                <svg width="20" height="21" viewBox="0 0 20 21" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path
                        d="M9.16667 16.3333C12.8486 16.3333 15.8333 13.3486 15.8333 9.66667C15.8333 5.98477 12.8486 3 9.16667 3C5.48477 3 2.5 5.98477 2.5 9.66667C2.5 13.3486 5.48477 16.3333 9.16667 16.3333Z"
                        stroke="currentColor"
                        stroke-width="1.5"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                    <path d="M17.4999 18L13.8749 14.375" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </button>
        </div>
    </form>
    <ul class="header__mobile-menu">
        <li class="header__mobile-menu-item {{ request()->routeIs('home') ? 'active' : '' }}">
            <a href="{{ route('home') }}" class="header__mobile-menu-item-link {{ request()->routeIs('home') ? 'active' : '' }}">Home</a>
        </li>
        <li class="header__mobile-menu-item {{ request()->routeIs('shop', 'category.show', 'products.show') ? 'active' : '' }}">
            <a href="{{ route('shop') }}" class="header__mobile-menu-item-link {{ request()->routeIs('shop', 'category.show', 'products.show') ? 'active' : '' }}">Shop</a>
        </li>
        <li class="header__mobile-menu-item {{ $isPagesActive ? 'active' : '' }}">
            <a href="#" class="header__mobile-menu-item-link {{ $isPagesActive ? 'active' : '' }}">
                Pages
                <span class="drop-icon">
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M3.33332 5.66667L7.99999 10.3333L12.6667 5.66667" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </span>
            </a>
            <ul class="header__mobile-dropdown-menu">
                <li class="header__mobile-dropdown-menu-link {{ $isOurStory ? 'active' : '' }}">
                    <a href="{{ route('our-story') }}">Our Story</a>
                </li>
                <li class="header__mobile-dropdown-menu-link {{ $isOurMission ? 'active' : '' }}">
                    <a href="{{ route('our-mission') }}">Our Mission</a>
                </li>
                <li class="header__mobile-dropdown-menu-link {{ $isFaqActive ? 'active' : '' }}">
                    <a href="{{ route('faq') }}">FAQ</a>
                </li>
            </ul>
        </li>
        <li class="header__mobile-menu-item {{ $isBlogActive ? 'active' : '' }}">
            <a href="{{ route('bloglist') }}" class="header__mobile-menu-item-link {{ $isBlogActive ? 'active' : '' }}">Blog</a>
        </li>
        <li class="header__mobile-menu-item {{ request()->routeIs('aboutus') ? 'active' : '' }}">
            <a href="{{ route('aboutus') }}" class="header__mobile-menu-item-link {{ request()->routeIs('aboutus') ? 'active' : '' }}">About Us</a>
        </li>
        <li class="header__mobile-menu-item {{ request()->routeIs('contact') ? 'active' : '' }}">
            <a href="{{ route('contact') }}" class="header__mobile-menu-item-link {{ request()->routeIs('contact') ? 'active' : '' }}">Contact Us</a>
        </li>
        @guest
            <li class="header__mobile-menu-item">
                <a href="{{ route('sign-in') }}" class="header__mobile-menu-item-link {{ request()->routeIs('sign-in') ? 'active' : '' }}">Sign In</a>
            </li>
            <li class="header__mobile-menu-item">
                <a href="{{ route('create-account') }}" class="header__mobile-menu-item-link {{ request()->routeIs('create-account') ? 'active' : '' }}">Sign Up</a>
            </li>
        @else
            <li class="header__mobile-menu-item">
                <a href="{{ route('user-dashboard') }}" class="header__mobile-menu-item-link {{ request()->routeIs('user-dashboard') ? 'active' : '' }}">User Dashboard</a>
            </li>
            <li class="header__mobile-menu-item">
                <a href="{{ route('order-history') }}" class="header__mobile-menu-item-link {{ request()->routeIs('order-history') ? 'active' : '' }}">Order History</a>
            </li>
            <li class="header__mobile-menu-item">
                <a href="{{ route('wishlist') }}" class="header__mobile-menu-item-link {{ request()->routeIs('wishlist') ? 'active' : '' }}">Wishlist</a>
            </li>
            <li class="header__mobile-menu-item">
                <a href="{{ route('account-setting') }}" class="header__mobile-menu-item-link {{ request()->routeIs('account-setting') ? 'active' : '' }}">Account Settings</a>
            </li>
            <li class="header__mobile-menu-item">
                <a href="{{ route('logout') }}" class="header__mobile-menu-item-link" onclick="event.preventDefault(); document.getElementById('header-logout-form').submit();">Logout</a>
            </li>
        @endguest
    </ul>
</div>
<div class="header__mobile-bottom">
    @auth
        <div class="header__mobile-user">
            <div class="header__mobile-user--img">
                <img src="{{ asset('images/user/img-03.png') }}" alt="{{ auth()->user()->name }}">
            </div>
            <div class="header__mobile-user--info">
                <h2 class="font-body--lg-500">{{ auth()->user()->name }}</h2>
                <p class="font-body--md-400">{{ auth()->user()->email }}</p>
            </div>
        </div>
    @else
        <div class="header__mobile-action">
            <a href="{{ route('sign-in') }}" class="button button--md">Sign in</a>
            <a href="{{ route('create-account') }}" class="button button--md button--disable">Sign up</a>
        </div>
    @endauth
</div>
</div>
</div>
</header>