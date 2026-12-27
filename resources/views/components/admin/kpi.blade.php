@props(['label', 'value', 'now' => null, 'before' => null, 'href' => null, 'tone' => null, 'money' => false])
{{-- One headline figure. With now/before it also shows the change against the previous period of equal length.
    Not shown to staff who may not open the page behind it, or (money) who may not see revenue. --}}
@if (($href === null || \App\Support\AdminAccess::allowsUrl($href)) && (! $money || \App\Support\AdminAccess::allows('financial_reports.view')))
@php
    $change = null;
    if ($now !== null && $before !== null && (float) $before > 0) {
        $change = round(((float) $now - (float) $before) / (float) $before * 100);
    }
@endphp
<{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class(['ap-kpi', 'ap-kpi--'.$tone => $tone]) }}>
    <span class="ap-kpi__label">{{ $label }}</span>
    <strong class="ap-kpi__value">{{ $value }}</strong>
    @if ($before !== null)
        <span class="ap-kpi__note">
            @if ($change === null)
                {{ (float) $now > 0 ? 'None in the previous period' : 'None in either period' }}
            @elseif ($change == 0)
                Same as the previous period
            @else
                <b @class(['is-up' => $change > 0, 'is-down' => $change < 0])>{{ $change > 0 ? '▲' : '▼' }} {{ number_format(abs($change)) }}%</b> vs previous period
            @endif
        </span>
    @elseif (trim($slot) !== '')
        <span class="ap-kpi__note">{{ $slot }}</span>
    @endif
</{{ $href ? 'a' : 'div' }}>
@endif
