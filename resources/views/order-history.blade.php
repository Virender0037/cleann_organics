<x-layouts.app :noindex="true" meta-title="Order history">
    <x-frontend.account-page :title="$activeOnly ? 'Active Orders' : 'Order History'" active="orders" :items="[['My account', route('user-dashboard')], ['Orders', route('order-history')]]">
        <x-slot:actions>
            <div class="order-filter-tabs sf-tabs" aria-label="Filter orders" role="group">
                <a href="{{ route('order-history') }}" class="{{ $activeOnly ? '' : 'is-active' }}" @unless ($activeOnly) aria-current="page" @endunless>All orders</a>
                <a href="{{ route('order-history', ['status' => 'active']) }}" class="{{ $activeOnly ? 'is-active' : '' }}" @if ($activeOnly) aria-current="page" @endif>Active orders</a>
            </div>
        </x-slot:actions>
        @if ($orders->isEmpty())
            <div class="sf-empty">
                <p>{{ $activeOnly ? 'You have no active orders right now.' : "You haven't placed any orders yet." }}</p>
                <a href="{{ route('shop') }}" class="button button--md">Start Shopping</a>
            </div>
        @else
            <ul class="sf-orders">
                @foreach ($orders as $order)
                    <x-frontend.order-row :order="$order" />
                @endforeach
            </ul>
            {{ $orders->onEachSide(2)->links('vendor.pagination.shop') }}
        @endif
    </x-frontend.account-page>

    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
    <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ admin_asset('js/main.js') }}"></script>
</x-layouts.app>
