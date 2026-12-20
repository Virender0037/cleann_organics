<body class="ap" data-pc-preset="preset-1" data-pc-direction="ltr" data-pc-theme="light">
<script>try { if (localStorage.getItem('apNavCollapsed') === '1') document.body.classList.add('ap-nav-collapsed'); } catch (e) {}</script>
<a class="ap-skip" href="#ap-main">Skip to content</a>

<nav class="ap-sidebar" id="ap-sidebar" aria-label="Admin">
    <div class="ap-sidebar__brand">
        <a href="{{ route('admin.dashboard') }}">
            <img src="{{ asset('assets/images/vertical-logo.jpeg') }}" alt="Cleann Organics admin" width="180" height="40">
        </a>
        <button type="button" class="ap-icon-btn ap-sidebar__close" data-ap-nav-close aria-label="Close menu"><i class="ph ph-x" aria-hidden="true"></i></button>
    </div>

    <div class="ap-sidebar__scroll">
        <ul class="ap-nav">
            <li>
                <a href="{{ route('admin.dashboard') }}" @class(['ap-nav__link', 'is-active' => request()->routeIs('admin.dashboard')]) @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif>
                    <i class="ph ph-house-line" aria-hidden="true"></i> Dashboard
                </a>
            </li>

            @foreach (\App\Support\AdminNavigation::groups() as $group)
                <li @class(['ap-nav__group', 'is-open' => $group['active']])>
                    <button type="button" class="ap-nav__link" aria-expanded="{{ $group['active'] ? 'true' : 'false' }}" aria-controls="ap-nav-{{ $loop->index }}" data-ap-nav-group>
                        <i class="ph {{ $group['icon'] }}" aria-hidden="true"></i> {{ $group['label'] }}
                        <i class="ph ph-caret-down ap-nav__caret" aria-hidden="true"></i>
                    </button>
                    <ul class="ap-nav__sub" id="ap-nav-{{ $loop->index }}">
                        @foreach ($group['items'] as $item)
                            <li>
                                <a href="{{ $item['url'] }}" @class(['is-active' => $item['active']]) @if ($item['active']) aria-current="page" @endif>
                                    {{ $item['label'] }}
                                    @if ($item['tag'])<small>{{ $item['tag'] }}</small>@endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ul>
    </div>
</nav>
<div class="ap-backdrop" data-ap-nav-close></div>
