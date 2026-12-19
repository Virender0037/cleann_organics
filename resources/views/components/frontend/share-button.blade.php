{{--
    Share trigger for a product. public/js/share.js opens ONE shared <dialog> per page with WhatsApp, Facebook,
    Telegram, Email, Copy link and (where the browser supports it) the device share sheet, which is also how a link
    reaches Instagram or YouTube: neither offers a web "share this URL" endpoint, so no fake buttons for them.
    No third-party scripts, no tracking. Without JavaScript the button does nothing harmful (type="button").

    variant: "card" (round icon in .cards-md__favs-list), "pdp" (product page action row), "inline" (wishlist rows).
    variantInput: CSS selector of an input holding the selected variant id (product page), appended as ?variant=
    only when it differs from defaultVariant, since ProductController restores ?variant= for the product's own
    active variants.
--}}
@props([
    'url',
    'title',
    'variant' => 'card',
    'variantInput' => null,
    'defaultVariant' => null,
])
@php
    $classes = [
        'card' => 'action-btn share-trigger share-trigger--card',
        'pdp' => 'button-fav share-trigger share-trigger--pdp',
        'inline' => 'share-trigger share-trigger--inline',
    ][$variant] ?? 'action-btn share-trigger';
@endphp
<button
    type="button"
    {{ $attributes->merge(['class' => $classes]) }}
    data-share-open
    data-share-url="{{ $url }}"
    data-share-title="{{ $title }}"
    @if ($variantInput) data-share-variant-input="{{ $variantInput }}" data-share-default-variant="{{ $defaultVariant }}" @endif
    aria-haspopup="dialog"
    aria-label="Share {{ $title }}"
>
    <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
        <circle cx="15" cy="4.5" r="2.25" stroke="currentColor" stroke-width="1.5" />
        <circle cx="5" cy="10" r="2.25" stroke="currentColor" stroke-width="1.5" />
        <circle cx="15" cy="15.5" r="2.25" stroke="currentColor" stroke-width="1.5" />
        <path d="M7 8.9l6-3.3M7 11.1l6 3.3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
    </svg>
</button>
