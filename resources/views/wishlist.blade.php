<x-layouts.app :noindex="true" meta-title="Wishlist">
    <x-frontend.account-page title="My Wishlist" active="wishlist" :items="[['My account', route('user-dashboard')], ['Wishlist', route('wishlist')]]">
        @if ($lines->isEmpty())
            <div class="sf-empty">
                <x-frontend.icon name="heart" :size="40" />
                <p>Your wishlist is empty.</p>
                <a href="{{ route('shop') }}" class="button button--md">Continue Shopping</a>
            </div>
        @else
            {{-- wishlist.js is not loaded here on purpose: the heart submits normally, so a removed product leaves the page. --}}
            <div class="sf-grid sf-grid--3">
                @foreach ($lines as $line)
                    <x-frontend.product-card :product="$line->product" source="wishlist" :heading-level="2" />
                @endforeach
            </div>
        @endif
    </x-frontend.account-page>

    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
    <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ admin_asset('js/main.js') }}"></script>
    <script src="{{ admin_asset('js/cart.js') }}"></script>
    <script src="{{ admin_asset('js/compare-prices.js') }}"></script>
    <script src="{{ admin_asset('js/share.js') }}"></script>
</x-layouts.app>
