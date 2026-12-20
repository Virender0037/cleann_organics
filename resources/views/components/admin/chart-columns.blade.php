@props(['title', 'total' => null, 'points', 'field', 'money' => false, 'unit' => '', 'empty' => 'Nothing recorded in this period.'])
{{-- Columns over time, drawn in plain HTML. Every value is also in the table below the chart. --}}
@php
    $values = array_column($points, $field);
    $max = $values ? max($values) : 0;
    $show = fn ($value) => $money ? '₹'.number_format((float) $value, 2) : number_format((float) $value).($unit ? ' '.((int) $value === 1 ? $unit : $unit.'s') : '');

    // A round axis top of four equal steps (counts never get fractional steps).
    $step = $max / 4;
    if ($step > 0) {
        $power = 10 ** floor(log10($step));
        foreach ([1, 2, 2.5, 5, 10] as $nice) {
            if ($nice * $power >= $step) { $step = $nice * $power; break; }
        }
        if (! $money) { $step = max(1, ceil($step)); }
    }
    $steps = $step > 0 ? (int) ceil($max / $step) : 0;
    $top = $step * $steps;
    $tick = fn ($value) => ($money ? '₹' : '').($top >= 10000 ? rtrim(rtrim(number_format($value / 1000, 1), '0'), '.').'K' : number_format($value));
    $every = max(1, (int) ceil(count($points) / 8));
@endphp
<section {{ $attributes->class('card ap-chart') }}>
    <header class="ap-chart__head">
        <h2>{{ $title }}</h2>
        @if ($total !== null)<strong>{{ $total }}</strong>@endif
    </header>
    @if ($max <= 0)
        <x-admin.empty-state icon="ph ph-chart-bar">{{ $empty }}</x-admin.empty-state>
    @else
        <div class="ap-chart__plot" role="img" aria-label="{{ $title }}. Highest: {{ $show($max) }}. The table below lists every value." data-ap-chart>
            <div class="ap-chart__axis" aria-hidden="true">
                @for ($i = $steps; $i >= 0; $i--)<span>{{ $tick($step * $i) }}</span>@endfor
            </div>
            <div class="ap-chart__area" style="--rows: {{ $steps }}">
                @foreach ($points as $point)
                    <div class="ap-chart__slot" data-tip="{{ $show($point[$field]) }}" data-tip-label="{{ $point['label'] }}">
                        <i style="height: {{ round($point[$field] / $top * 100, 2) }}%"></i>
                    </div>
                @endforeach
            </div>
            <div class="ap-chart__labels" aria-hidden="true">
                @foreach ($points as $point)<span @class(['ap-wide-only' => $loop->index % ($every * 2) !== 0])>{{ $loop->index % $every === 0 ? $point['short'] : '' }}</span>@endforeach
            </div>
        </div>
        <details class="ap-chart__table">
            <summary>Show as table</summary>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead><tr><th scope="col">Period</th><th scope="col" class="text-end">{{ $title }}</th></tr></thead>
                    <tbody>
                        @foreach ($points as $point)
                            @if ($point[$field] > 0)<tr><td>{{ $point['label'] }}</td><td class="text-end">{{ $show($point[$field]) }}</td></tr>@endif
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="ap-note">Periods with nothing recorded are left out of the table.</p>
        </details>
    @endif
</section>
