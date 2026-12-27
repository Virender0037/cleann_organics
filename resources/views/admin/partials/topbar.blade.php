@php($admin = auth()->user())
<header class="ap-topbar">
    <button type="button" class="ap-icon-btn" data-ap-nav-toggle aria-controls="ap-sidebar" aria-label="Show or hide the menu"><i class="ph ph-list" aria-hidden="true"></i></button>

    <form class="ap-search" action="{{ route('admin.search') }}" method="GET" role="search">
        <i class="ph ph-magnifying-glass" aria-hidden="true"></i>
        <input type="search" name="q" value="{{ request()->routeIs('admin.search') && is_string(request('q')) ? request('q') : '' }}" maxlength="100" placeholder="Search orders, customers, products" aria-label="Search orders, customers, products and pages" autocomplete="off">
    </form>

    <div class="ap-topbar__end">
        <a class="ap-icon-btn" href="{{ url('/') }}" target="_blank" rel="noopener" title="View store" aria-label="View store (opens a new tab)"><i class="ph ph-storefront" aria-hidden="true"></i></a>

        <details class="ap-menu" data-ap-menu>
            <summary class="ap-icon-btn" aria-label="{{ count($alerts) ? count($alerts).' things need attention' : 'Notifications: nothing waiting' }}" title="Notifications">
                <i class="ph ph-bell" aria-hidden="true"></i>
                @if (count($alerts))<span class="ap-dot" aria-hidden="true"></span>@endif
            </summary>
            <div class="ap-menu__panel">
                <p class="ap-menu__title">Needs attention</p>
                @forelse ($alerts as $alert)
                    <a href="{{ $alert['url'] }}"><i class="ph {{ $alert['icon'] }}" aria-hidden="true"></i> {{ $alert['text'] }}</a>
                @empty
                    <p class="ap-menu__empty">Nothing is waiting for you.</p>
                @endforelse
            </div>
        </details>

        <details class="ap-menu" data-ap-menu>
            <summary class="ap-user" aria-label="Your account" title="Your account">
                @if ($admin?->avatar && \Illuminate\Support\Facades\Storage::disk('public')->exists($admin->avatar))
                    <img src="{{ storage_image_url($admin->avatar, asset('images/placeholders/product.svg')) }}" alt="" width="34" height="34">
                @else
                    <span aria-hidden="true">{{ mb_strtoupper(mb_substr((string) $admin?->name, 0, 1)) ?: 'A' }}</span>
                @endif
            </summary>
            <div class="ap-menu__panel">
                <p class="ap-menu__title">{{ $admin?->name }}<small>{{ $admin?->email }}</small></p>
                <a href="{{ route('admin.profile.edit') }}"><i class="ph ph-user-circle" aria-hidden="true"></i> My profile</a>
                <form method="POST" action="{{ route('admin.profile.theme') }}" data-ap-theme-form>
                    @csrf @method('PUT')
                    <fieldset class="ap-theme">
                        <legend>Colours</legend>
                        @foreach (['light' => 'Light', 'dark' => 'Dark', 'system' => 'System'] as $value => $label)
                            <button type="submit" name="theme" value="{{ $value }}" aria-pressed="{{ ($admin?->admin_theme ?: 'light') === $value ? 'true' : 'false' }}">{{ $label }}</button>
                        @endforeach
                    </fieldset>
                </form>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button type="submit"><i class="ph ph-sign-out" aria-hidden="true"></i> Sign out</button>
                </form>
            </div>
        </details>
    </div>
</header>
