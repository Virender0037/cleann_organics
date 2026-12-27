<x-admin-layout title="Cancellation requests">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Sales'], ['label' => 'Cancellations']]" />
    <x-admin.page-header title="Cancellation requests" subtitle="Requests from customers and staff. Approving one cancels the order." />
    @include('admin.partials.alerts')

    <x-admin.table-card title="Requests">
        <x-slot:toolbar>
            <x-admin.filter-toolbar action="{{ route('admin.sales.cancellations.index') }}">
                <div class="col-md-4"><input type="search" name="search" class="form-control" aria-label="Order number" placeholder="Order number" maxlength="100" value="{{ is_string(request('search')) ? request('search') : '' }}"></div>
                <div class="col-md-3"><select name="status" class="form-select" aria-label="Status"><option value="">Any status</option>@foreach (['requested' => 'Waiting for a decision', 'processing' => 'Waiting for the courier', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach</select></div>
            </x-admin.filter-toolbar>
        </x-slot:toolbar>
        <x-slot:head><th>Order</th><th>Customer</th><th>What</th><th>Reason</th><th>Asked by</th><th>Status</th><th><span class="visually-hidden">Actions</span></th></x-slot:head>
        @forelse ($cancellations as $cancellation)
            <tr>
                <td><strong>#{{ $cancellation->order->order_number }}</strong><br><small class="text-muted">{{ $cancellation->created_at->inStoreTime()->format('d M Y, g:i A') }}</small></td>
                <td>{{ $cancellation->order->user?->name ?? '—' }}</td>
                <td>{{ $cancellation->scope === 'partial' ? 'Some items' : 'Whole order' }}</td>
                <td>{{ \Illuminate\Support\Str::limit($cancellation->reason, 80) }}</td>
                <td>{{ $cancellation->requested_by_type === 'staff' ? $cancellation->requester_name.' (staff)' : 'Customer' }}</td>
                <td><x-admin.status-badge :status="$cancellation->status" :label="$cancellation->status === 'processing' ? 'Waiting for the courier' : null" :map="['processing' => 'warning']" /></td>
                <td class="text-end">@adminroute('admin.sales.cancellations.show')<a class="btn btn-sm btn-light-secondary" href="{{ route('admin.sales.cancellations.show', $cancellation) }}">Open<span class="visually-hidden"> request for order {{ $cancellation->order->order_number }}</span></a>@endadminroute</td>
            </tr>
        @empty
            <tr><td colspan="7"><x-admin.empty-state>No cancellation requests.</x-admin.empty-state></td></tr>
        @endforelse
        <x-slot:pagination>{{ $cancellations->links() }}</x-slot:pagination>
    </x-admin.table-card>
</main>
</x-admin-layout>
