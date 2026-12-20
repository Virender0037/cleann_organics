{{-- One homepage product section: a grid on larger screens, a swipeable rail on phones (CSS only, one copy of the markup). --}}
@props(['title', 'products', 'viewAllUrl' => null, 'sectionClass' => 'home-collection section section--md', 'intro' => null, 'source' => 'homepage'])
@if ($products->isNotEmpty())
<section class="{{ $sectionClass }}">
    <div class="container">
        <div class="sf-head">
            <div>
                <h2 class="sf-head__title">{{ $title }}</h2>
                @if ($intro)<p class="sf-head__intro">{{ $intro }}</p>@endif
            </div>
            @if ($viewAllUrl)<a href="{{ $viewAllUrl }}" class="sf-head__link" aria-label="View all: {{ $title }}">View all<x-frontend.icon name="arrow-right" :size="18" /></a>@endif
        </div>
        <div class="sf-grid sf-grid--rail">
            @foreach ($products as $product)
                <x-frontend.product-card :product="$product" :source="$source" />
            @endforeach
        </div>
    </div>
</section>
@endif
