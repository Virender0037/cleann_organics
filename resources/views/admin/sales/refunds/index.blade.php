<x-admin-layout title="Refunds">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Sales'], ['label' => 'Refunds']]" />
    <x-admin.page-header title="Refunds" subtitle="Every refund is requested, approved and then paid, each by someone with that permission">
        <x-slot:actions>@adminroute('admin.sales.refunds.export')<a class="btn btn-light-secondary" href="{{ route('admin.sales.refunds.export', request()->query()) }}"><i class="ph ph-download-simple me-1" aria-hidden="true"></i> Export CSV</a>@endadminroute</x-slot:actions>
    </x-admin.page-header>
    @include('admin.partials.alerts')

    <x-admin.table-card title="Refunds">
        <x-slot:toolbar>
            <x-admin.filter-toolbar action="{{ route('admin.sales.refunds.index') }}">
                <div class="col-md-4"><input type="search" name="search" class="form-control" aria-label="Refund, order or reference" placeholder="Refund, order or reference" maxlength="100" value="{{ is_string(request('search')) ? request('search') : '' }}"></div>
                <div class="col-md-3"><select name="status" class="form-select" aria-label="Status"><option value="">Any status</option>@foreach (\App\Models\Refund::STATUSES as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-3"><select name="source" class="form-select" aria-label="Why"><option value="">Any reason</option>@foreach (\App\Models\Refund::SOURCES as $key => $label)<option value="{{ $key }}" @selected(request('source') === $key)>{{ $label }}</option>@endforeach</select></div>
            </x-admin.filter-toolbar>
        </x-slot:toolbar>
        <x-slot:head><th>Refund</th><th>Order</th><th>Customer</th><th class="text-end">Amount</th><th>Why</th><th>Status</th><th><span class="visually-hidden">Actions</span></th></x-slot:head>
        @forelse ($refunds as $refund)
            <tr>
                <td><strong>{{ $refund->refund_number }}</strong>@if ($refund->is_test) <span class="badge bg-light text-dark">Test</span>@endif<br><small class="text-muted">{{ $refund->created_at->inStoreTime()->format('d M Y, g:i A') }}</small></td>
                <td>#{{ $refund->order->order_number }}</td>
                <td>{{ $refund->order->user?->name ?? '—' }}</td>
                <td class="text-end text-nowrap">{{ \App\Support\Money::show($refund->amount_paise) }}</td>
                <td>{{ \App\Models\Refund::SOURCES[$refund->source] ?? $refund->source }}</td>
                <td><x-admin.status-badge :status="$refund->status" :label="$refund->statusLabel()" :map="['pending_approval' => 'warning', 'processing' => 'info', 'processed' => 'success']" /></td>
                <td class="text-end">@adminroute('admin.sales.refunds.show')<a class="btn btn-sm btn-light-secondary" href="{{ route('admin.sales.refunds.show', $refund) }}">Open<span class="visually-hidden"> {{ $refund->refund_number }}</span></a>@endadminroute</td>
            </tr>
        @empty
            <tr><td colspan="7"><x-admin.empty-state>No refunds.</x-admin.empty-state></td></tr>
        @endforelse
        <x-slot:pagination>{{ $refunds->links() }}</x-slot:pagination>
    </x-admin.table-card>
</main>
</x-admin-layout>
