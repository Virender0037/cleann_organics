<x-admin-layout title="Activity logs">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Administration'], ['label' => 'Activity logs']]" />
    <x-admin.page-header title="Activity logs" subtitle="What was done in this panel, by whom. Entries cannot be edited or deleted.">
        <x-slot:actions>
            @adminroute('admin.administration.activity-logs.export')
                <a href="{{ route('admin.administration.activity-logs.export', request()->query()) }}" class="btn btn-light-secondary"><i class="ph ph-download-simple me-1" aria-hidden="true"></i> Export CSV</a>
            @endadminroute
        </x-slot:actions>
    </x-admin.page-header>
    @include('admin.partials.alerts')

    <section class="card"><div class="card-body">
        <x-admin.filter-toolbar action="{{ route('admin.administration.activity-logs.index') }}">
            <div class="col-md-3"><input type="search" name="search" class="form-control" aria-label="Search person, record or action" placeholder="Person, record or action" maxlength="100" value="{{ is_string(request('search')) ? request('search') : '' }}"></div>
            <div class="col-md-3">
                <select name="module" class="form-select" aria-label="Area">
                    <option value="">All areas</option>
                    @foreach ($modules as $key => $label)<option value="{{ $key }}" @selected(request('module') === $key)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="outcome" class="form-select" aria-label="Result">
                    <option value="">Any result</option>
                    @foreach (['success' => 'Success', 'failed' => 'Failed', 'denied' => 'Refused'] as $key => $label)<option value="{{ $key }}" @selected(request('outcome') === $key)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2"><input type="date" name="from" class="form-control" aria-label="From date" value="{{ is_string(request('from')) ? request('from') : '' }}"></div>
            <div class="col-md-2"><input type="date" name="to" class="form-control" aria-label="To date" value="{{ is_string(request('to')) ? request('to') : '' }}"></div>
        </x-admin.filter-toolbar>
        @include('admin.administration.activity-logs._table')
        <div class="d-flex justify-content-end">{{ $logs->links() }}</div>
    </div></section>
</main>
</x-admin-layout>
