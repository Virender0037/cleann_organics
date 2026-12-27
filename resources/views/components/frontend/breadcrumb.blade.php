{{-- One breadcrumb for every customer page. $items: list of [label, url]; the last one is the current page. --}}
@props(['items' => []])
<x-frontend.breadcrumb-data :items="$items" />
<div class="section breedcrumb">
    <div class="breedcrumb__img-wrapper">
        <div class="container">
            <ul class="breedcrumb__content">
                <li><a href="{{ route('home') }}">Home<span>/</span></a></li>
                @foreach ($items as [$label, $url])
                    <li @class(['active' => $loop->last])><a href="{{ $url }}" @if ($loop->last) aria-current="page" @endif>{{ $label }}@unless ($loop->last)<span>/</span>@endunless</a></li>
                @endforeach
            </ul>
        </div>
    </div>
</div>
