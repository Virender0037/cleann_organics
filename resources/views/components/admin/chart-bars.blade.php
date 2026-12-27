@props(['title', 'rows', 'empty' => 'Nothing recorded in this period.'])
{{-- Ranked bars with the name and value written out, so nothing depends on colour or hovering. --}}
@php($max = $rows ? max(array_column($rows, 'value')) : 0)
<section {{ $attributes->class('card ap-chart') }}>
    <header class="ap-chart__head"><h2>{{ $title }}</h2></header>
    @if ($max <= 0)
        <x-admin.empty-state icon="ph ph-chart-bar-horizontal">{{ $empty }}</x-admin.empty-state>
    @else
        <ul class="ap-bars">
            @foreach ($rows as $row)
                <li>
                    <div class="ap-bars__text">
                        @if (\App\Support\AdminAccess::allowsUrl($row['url'] ?? null))<a href="{{ $row['url'] }}">{{ $row['label'] }}</a>@else<span>{{ $row['label'] }}</span>@endif
                        <strong>{{ $row['display'] ?? number_format($row['value']) }}</strong>
                    </div>
                    <div class="ap-bars__track" aria-hidden="true"><i style="width: {{ round($row['value'] / $max * 100, 2) }}%"></i></div>
                    @if (! empty($row['note']))<small>{{ $row['note'] }}</small>@endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
