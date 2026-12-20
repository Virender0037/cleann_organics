@props(['active' => null])
<nav class="sf-acnav" aria-label="Account">
    <ul>
        @foreach ([
            ['dashboard', 'Dashboard', 'grid', route('user-dashboard')],
            ['orders', 'Orders', 'box', route('order-history')],
            ['wishlist', 'Wishlist', 'heart', route('wishlist')],
            ['addresses', 'Addresses', 'pin', route('account-setting').'#addresses'],
            ['settings', 'Account settings', 'settings', route('account-setting')],
        ] as [$key, $label, $icon, $url])
            <li><a href="{{ $url }}" @class(['is-active' => $active === $key]) @if ($active === $key) aria-current="page" @endif><x-frontend.icon :name="$icon" :size="20" />{{ $label }}</a></li>
        @endforeach
        <li>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"><x-frontend.icon name="logout" :size="20" />Log out</button>
            </form>
        </li>
    </ul>
</nav>
