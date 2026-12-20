<x-layouts.app :noindex="true" meta-title="My account">
    <x-frontend.account-page title="Hello, {{ $user->name }}" active="dashboard" :items="[['My account', route('user-dashboard')]]">
        <p class="sf-account__who">{{ $user->email }}@if ($user->phone) &middot; {{ $user->phone }}@endif <a href="{{ route('account-setting') }}">Edit profile</a></p>

        <dl class="sf-stats">
            @foreach ([
                ['Total Orders', $metrics['total'], route('order-history')],
                ['Active Orders', $metrics['active'], route('order-history', ['status' => 'active'])],
                ['Delivered', $metrics['delivered'], null],
                ['Cancelled', $metrics['cancelled'], null],
                ['Saved Addresses', $metrics['addresses'], route('account-setting').'#addresses'],
            ] as [$label, $value, $href])
                <div>
                    <dt>{{ $label }}</dt>
                    <dd>@if ($href)<a href="{{ $href }}" aria-label="{{ $label }}: {{ $value }}">{{ $value }}</a>@else{{ $value }}@endif</dd>
                </div>
            @endforeach
        </dl>

        <div class="sf-account__head">
            <h2>Recent Orders</h2>
            @if ($recentOrders->isNotEmpty())<a href="{{ route('order-history') }}" class="sf-link">View All<x-frontend.icon name="chevron-right" :size="18" /></a>@endif
        </div>
        @if ($recentOrders->isEmpty())
            <div class="sf-empty">
                <p>You haven't placed any orders yet.</p>
                <a href="{{ route('shop') }}" class="button button--md">Start Shopping</a>
            </div>
        @else
            <ul class="sf-orders">
                @foreach ($recentOrders as $order)
                    <x-frontend.order-row :order="$order" />
                @endforeach
            </ul>
        @endif
    </x-frontend.account-page>

    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
    <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ admin_asset('js/main.js') }}"></script>
</x-layouts.app>
