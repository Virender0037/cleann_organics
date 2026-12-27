<x-admin-layout :title="$report->title">
    <main id="ap-main" class="pc-container-edit">
        <x-admin.breadcrumb :items="[['label' => 'Reports'], ['label' => $report->title]]" />
        <x-admin.page-header :title="$report->title" :subtitle="$report->subtitle">
            <x-slot:actions>
                @adminroute('admin.reports.'.$slug.'.export')<a href="{{ route('admin.reports.'.$slug.'.export', request()->query()) }}" class="btn btn-light-secondary"><i class="ph ph-download-simple me-1" aria-hidden="true"></i> Export CSV</a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>

        @include('admin.partials.alerts')
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        <div class="ap-kpis">
            @foreach ($report->summary() as $box)
                <x-admin.kpi :label="$box[0]" :value="$box[1]">{{ $box[2] ?? '' }}</x-admin.kpi>
            @endforeach
        </div>

        <x-admin.table-card title="Details">
            <x-slot:toolbar>
                <x-admin.filter-toolbar action="{{ route('admin.reports.'.$slug.'.index') }}">
                    @if ($report->searchFor)
                        <div class="ap-filters__search">
                            <label for="f-search">Search</label>
                            <input type="search" id="f-search" name="search" class="form-control" maxlength="100" value="{{ $report->filter('search') }}" placeholder="{{ $report->searchFor }}">
                        </div>
                    @endif
                    @foreach ($report->selects() as $name => [$label, $options])
                        <div>
                            <label for="f-{{ $name }}">{{ $label }}</label>
                            <select id="f-{{ $name }}" name="{{ $name }}" class="form-select">
                                @if ($name !== 'dates')<option value="">All</option>@endif
                                @foreach ($options as $value => $text)<option value="{{ $value }}" @selected($report->filter($name) === (string) $value)>{{ $text }}</option>@endforeach
                            </select>
                        </div>
                    @endforeach
                    <div>
                        <label for="f-from">From</label>
                        <input type="date" id="f-from" name="from" class="form-control" value="{{ $report->day('from') }}">
                    </div>
                    <div>
                        <label for="f-to">To</label>
                        <input type="date" id="f-to" name="to" class="form-control" value="{{ $report->day('to') }}">
                    </div>
                </x-admin.filter-toolbar>
            </x-slot:toolbar>

            <x-slot:head>
                @foreach ($report->columns() as [$label, $type])<th @class(['text-end' => in_array($type, ['money', 'number'], true)])>{{ $label }}</th>@endforeach
            </x-slot:head>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($report->columns() as [$label, $type, $value])
                        @php $cell = $value($row); @endphp
                        <td @class(['text-end text-nowrap' => in_array($type, ['money', 'number'], true), 'text-nowrap' => in_array($type, ['date', 'day', 'order'], true)])>
                            @if ($type === 'order')
                                @if ($cell) @adminroute('admin.sales.orders.show')<a href="{{ route('admin.sales.orders.show', $cell) }}">@endadminroute #{{ $cell->order_number }} @adminroute('admin.sales.orders.show')</a>@endadminroute @else — @endif
                            @elseif ($type === 'status' && filled($cell))
                                <x-admin.status-badge :status="$cell" />
                            @else
                                {{ $report->shown($type, $cell) }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($report->columns()) }}"><x-admin.empty-state icon="ph ph-chart-bar">{{ $report->empty }}</x-admin.empty-state></td></tr>
            @endforelse
            <x-slot:pagination>{{ $rows->links() }}</x-slot:pagination>
        </x-admin.table-card>
        <p class="ap-note">{{ $report->note }}</p>
    </main>
</x-admin-layout>
