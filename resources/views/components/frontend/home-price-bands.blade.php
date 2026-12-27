{{-- "Explore our range": links to the Shop's own max_price filter; counts come from the same price rule, so a tile never
     leads to an empty page (bands without products are left out). --}}
@props(['bands'])
@php($visibleBands = collect($bands)->filter(fn ($band) => $band['count'] > 0))
@if ($visibleBands->isNotEmpty())
<section class="explore-range section section--md">
    <div class="container">
        <div class="sf-head"><h2 class="sf-head__title">Explore Our Range</h2></div>
        <div class="sf-bands">
            @foreach ($visibleBands as $band)
                <a href="{{ route('shop', ['max_price' => $band['max']]) }}" class="sf-band">
                    <span class="sf-band__img"><img src="{{ storage_image_url($band['image'], asset('images/placeholders/product.svg')) }}" alt="" loading="lazy" style="max-width:100%;"{{ image_sizes($band['image'], '(max-width: 767px) 45vw, 260px') }}></span>
                    <span class="sf-band__text"><strong>Under ₹{{ $band['max'] }}</strong><small>{{ $band['count'] }} {{ \Illuminate\Support\Str::plural('product', $band['count']) }}</small></span>
                    <x-frontend.icon name="arrow-right" :size="20" />
                </a>
            @endforeach
        </div>
    </div>
</section>
@endif
