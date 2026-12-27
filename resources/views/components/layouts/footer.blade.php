@php
    $siteLabel = $generalSettings['site_name'] ?? 'Cleann Organics';
    $phone = $generalSettings['company_phone'] ?? '+91-9999667014';
    $instagram = app(\App\Services\Storefront\StorefrontSettings::class)->instagramUrl();
    $columns = [
        'My account' => [['My Account', route('user-dashboard')], ['Order History', route('order-history')], ['Shopping Cart', route('shopping-cart')], ['Wishlist', route('wishlist')]],
        'Customer help' => [['FAQ', route('faq')], ['Shipping Policy', route('shipping-policy')], ['Refund & Return Policy', route('refund-return-policy')], ['Terms & Conditions', route('terms-and-conditions')], ['Privacy Policy', route('privacy-policy')], ['Disclaimer', route('disclaimer')]],
        'Company' => [['About Us', route('aboutus')], ['Our Story', route('our-story')], ['Our Mission', route('our-mission')], ['Blog', route('bloglist')], ['Contact Us', route('contact')]],
    ];
@endphp
<footer class="footer sf-footer">
    <div class="container">
        <div class="sf-footer__top">
            <div class="sf-footer__brand">
                @php($footerLogo = \App\Support\SiteImages::footerLogo($generalSettings))
                {{-- A dedicated footer logo is made for the dark footer; the shared logo is dark artwork, so it gets a light card. --}}
                <div @class(['footer__brand-info-logo', 'footer__brand-info-logo--own' => $footerLogo['dedicated']])>
                <a href="{{ route('home') }}" aria-label="{{ $generalSettings['site_name'] ?? 'Cleann Organics' }} — Home">
                <img src="{{ $footerLogo['url'] }}" {{ image_sizes($footerLogo['path'], '240px') }} loading="lazy"
                alt="{{ $generalSettings['site_name'] ?? 'Cleann Organics' }}"
                style="max-width:min(240px,100%);max-height:72px;">
                </a>
                </div>
                <ul class="sf-footer__contact">
                    <li><a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}"><x-frontend.icon name="phone" :size="18" /><span>{{ $phone }}</span></a></li>
                    @if (! empty($generalSettings['company_email']))
                        <li><a href="mailto:{{ $generalSettings['company_email'] }}"><x-frontend.icon name="mail" :size="18" /><span>{{ $generalSettings['company_email'] }}</span></a></li>
                    @endif
                    @if (! empty($generalSettings['company_address']))
                        <li><span class="sf-footer__line"><x-frontend.icon name="pin" :size="18" /><span>{{ $generalSettings['company_address'] }}</span></span></li>
                    @endif
                </ul>
                @if ($instagram)
                    <a href="{{ $instagram }}" target="_blank" rel="noopener noreferrer" class="sf-footer__social">Follow us on Instagram</a>
                @endif
            </div>
            @foreach ($columns as $heading => $links)
                <nav class="sf-footer__col" aria-label="{{ $heading }}">
                    <h2>{{ $heading }}</h2>
                    <ul>
                        @foreach ($links as [$label, $url])
                            <li><a href="{{ $url }}">{{ $label }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endforeach
            @if ($footerCategories->isNotEmpty())
                <nav class="sf-footer__col" aria-label="Categories">
                    <h2>Categories</h2>
                    <ul>
                        @foreach ($footerCategories as $footerCategory)
                            <li><a href="{{ route('category.show', $footerCategory->slug) }}">{{ $footerCategory->name }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endif
        </div>
        <p class="sf-footer__bottom">{{ $siteLabel }} © {{ now()->year }}. All Rights Reserved</p>
    </div>
</footer>

@unless (request()->routeIs('checkout', 'orders.pay', 'orders.manual-upi.pay', 'products.show'))
    <nav class="sf-tabbar" aria-label="Quick links">
        <a href="{{ route('home') }}" @if (request()->routeIs('home')) aria-current="page" @endif><x-frontend.icon name="home" />Home</a>
        <a href="{{ route('shop') }}" @if (request()->routeIs('shop', 'category.show')) aria-current="page" @endif><x-frontend.icon name="grid" />Shop</a>
        <a href="{{ route('wishlist') }}" @if (request()->routeIs('wishlist')) aria-current="page" @endif><span class="sf-tabbar__icon"><x-frontend.icon name="heart" /><span class="sf-count" data-wishlist-count>{{ app(\App\Services\Storefront\WishlistService::class)->count() }}</span></span>Wishlist</a>
        <a href="{{ route('shopping-cart') }}" @if (request()->routeIs('shopping-cart')) aria-current="page" @endif><span class="sf-tabbar__icon"><x-frontend.icon name="bag" /><span class="sf-count" data-cart-count>{{ (int) request()->attributes->get('storefront.cart-count', 0) }}</span></span>Cart</a>
        <a href="{{ auth()->check() ? route('user-dashboard') : route('sign-in') }}" @if (request()->routeIs('user-dashboard', 'order-history', 'account-setting', 'orders.show', 'sign-in')) aria-current="page" @endif><x-frontend.icon name="user" />Account</a>
    </nav>
@endunless
<script src="{{ admin_asset('js/storefront.js') }}" defer></script>
