{{-- One outline icon set for the storefront. Decorative by default: give the surrounding control its own label. --}}
@props(['name', 'size' => 22])
@php
    $paths = [
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.8-3.8"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4.5 20.5c1-3.8 4-5.5 7.5-5.5s6.500 1.700 7.500 5.500"/>',
        'heart' => '<path d="M12 20.300S3.500 15.400 3.500 9.200A4.700 4.700 0 0 1 12 6.500a4.700 4.700 0 0 1 8.500 2.700c0 6.200-8.500 11.100-8.500 11.100Z"/>',
        'bag' => '<path d="M5 8h14l1 12.500H4L5 8Z"/><path d="M8.500 10.500V7a3.500 3.500 0 0 1 7 0v3.500"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h10"/>',
        'close' => '<path d="m6 6 12 12M18 6 6 18"/>',
        'home' => '<path d="m3.500 11 8.500-7 8.500 7"/><path d="M5.500 9.500V20h13V9.500"/><path d="M10 20v-5.500h4V20"/>',
        'grid' => '<rect x="4" y="4" width="6.500" height="6.500" rx="1.500"/><rect x="13.500" y="4" width="6.500" height="6.500" rx="1.500"/><rect x="4" y="13.500" width="6.500" height="6.500" rx="1.500"/><rect x="13.500" y="13.500" width="6.500" height="6.500" rx="1.500"/>',
        'chevron-down' => '<path d="m6 9.500 6 6 6-6"/>',
        'chevron-right' => '<path d="m9.500 6 6 6-6 6"/>',
        'chevron-left' => '<path d="m14.500 6-6 6 6 6"/>',
        'arrow-right' => '<path d="M4 12h16M14 6l6 6-6 6"/>',
        'phone' => '<path d="M6.500 3.500h3l1.500 4.500-2 1.500a12 12 0 0 0 5.500 5.500l1.500-2 4.500 1.500v3a2 2 0 0 1-2.200 2A17 17 0 0 1 4.500 5.700a2 2 0 0 1 2-2.200Z"/>',
        'mail' => '<rect x="3.500" y="5.500" width="17" height="13" rx="2"/><path d="m4 7 8 6 8-6"/>',
        'pin' => '<path d="M12 21s7-6.200 7-11.500a7 7 0 0 0-14 0C5 14.800 12 21 12 21Z"/><circle cx="12" cy="9.500" r="2.500"/>',
        'truck' => '<path d="M3 6.500h11v10H3zM14 10h4l3 3.500v3h-7z"/><circle cx="7.500" cy="17.500" r="2"/><circle cx="17" cy="17.500" r="2"/>',
        'shield' => '<path d="M12 3.500 5 6v5.500c0 4.500 3 7.700 7 9 4-1.300 7-4.500 7-9V6l-7-2.500Z"/><path d="m9 12 2.200 2.200L15.500 10"/>',
        'leaf' => '<path d="M5 19C4 10 10 4.500 20 4.500 20.500 14 15 20 7 18.500"/><path d="M4 21c2-5 5.500-8.500 10-10.500"/>',
        'filter' => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',
        'check' => '<path d="m5 12.500 4.500 4.500L19 7.500"/>',
        'clock' => '<circle cx="12" cy="12" r="8.500"/><path d="M12 7.500V12l3 2"/>',
        'box' => '<path d="m12 3.500 8 4v9l-8 4-8-4v-9l8-4Z"/><path d="m4 7.500 8 4 8-4M12 11.500v9"/>',
        'logout' => '<path d="M14 4.500H5.500v15H14M10 12h10.500M17 8.500l3.500 3.500-3.500 3.500"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 3.500v2.500M12 18v2.500M3.500 12H6M18 12h2.500M6 6l1.800 1.800M16.200 16.200 18 18M18 6l-1.800 1.800M7.800 16.200 6 18"/>',
        'zoom' => '<path d="M4 9.500V4h5.500M20 9.500V4h-5.500M4 14.500V20h5.500M20 14.500V20h-5.500"/>',
        'tag' => '<path d="M4 4.500h7.500L20 13l-7 7-8.500-8.500L4 4.500Z"/><circle cx="8.500" cy="8.800" r="1.200"/>',
        'return' => '<path d="M8.500 4.500 4 9l4.500 4.500"/><path d="M4 9h10.500a5.500 5.500 0 0 1 0 11H8"/>',
        'info' => '<circle cx="12" cy="12" r="8.500"/><path d="M12 11v5M12 7.800v.200"/>',
        'card' => '<rect x="3" y="5.500" width="18" height="13" rx="2"/><path d="M3 10h18M6.500 15h4"/>',
    ];
@endphp
<svg {{ $attributes->merge(['class' => 'icon']) }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">{!! $paths[$name] ?? '' !!}</svg>
