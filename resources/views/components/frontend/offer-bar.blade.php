{{--
    Cart offers: exactly the customer-facing offers of StorefrontSettings::offers(), so the thresholds and perks always
    match the shipping calculation and voucher issuing.

    $offers   list of ['threshold','title','perks','unlocked','remaining']
    $eligible merchandise value after discount, before shipping
--}}
@props(['offers' => [], 'eligible' => 0, 'compact' => false])
@php
    $next = collect($offers)->first(fn ($offer) => ! $offer['unlocked']);
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
    $top = max(1, (float) collect($offers)->max('threshold'));
    $percent = min(100, (int) floor($eligible / $top * 100));
@endphp
@if (count($offers))
<div class="sf-offer" role="region" aria-label="Cart offers">
    <p class="sf-offer__headline">
        @if ($next)
            Add <strong>₹{{ $fmt($next['remaining']) }}</strong> more to unlock {{ implode(' + ', $next['perks']) }}
        @else
            You've unlocked every offer: {{ implode(' + ', end($offers)['perks']) }}
        @endif
    </p>
    <div class="sf-offer__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}" aria-label="Progress to the last offer"><span style="width: {{ $percent }}%"></span></div>
    @unless ($compact)
    <ul class="sf-offer__list">
        @foreach ($offers as $offer)
            <li @class(['is-unlocked' => $offer['unlocked']])>
                <x-frontend.icon :name="$offer['unlocked'] ? 'check' : 'tag'" :size="18" />
                <span><strong>{{ $offer['title'] }}</strong> {{ implode(' + ', $offer['perks']) }}<em>{{ $offer['unlocked'] ? 'Unlocked' : '₹'.$fmt($offer['remaining']).' to go' }}</em></span>
            </li>
        @endforeach
    </ul>
    @endunless
</div>
@endif
