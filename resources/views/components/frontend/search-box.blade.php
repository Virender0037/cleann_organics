{{-- Product search with suggestions (storefront.js). Without JavaScript it is a plain form to the shop. --}}
@props(['id', 'value' => ''])
<form action="{{ route('shop') }}" method="GET" role="search" data-search data-suggest-url="{{ route('search.suggest') }}" {{ $attributes->merge(['class' => 'sf-search']) }}>
    <label for="{{ $id }}" class="visually-hidden">Search products</label>
    <x-frontend.icon name="search" :size="20" class="sf-search__icon" />
    <input type="search" id="{{ $id }}" name="search" value="{{ $value }}" placeholder="Search for products" autocomplete="off" maxlength="100"
        role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="{{ $id }}-list">
    <button type="submit" class="sf-search__go">Search</button>
    <div class="sf-suggest" id="{{ $id }}-list" role="listbox" aria-label="Search suggestions" hidden></div>
</form>
