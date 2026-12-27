<x-admin-layout title="Returns">

    <main id="ap-main" class="pc-container-edit">

        <x-admin.breadcrumb :items="[['label' => 'Sales'], ['label' => 'Returns']]" />
        <x-admin.page-header title="Returns" subtitle="Manage customer return requests and refunds">
            <x-slot:actions>
                @adminroute('admin.sales.returns.create')<a href="{{ route('admin.sales.returns.create') }}" class="btn btn-primary me-2">Open a return</a>@endadminroute
                @adminroute('admin.sales.returns.export')<a href="{{ route('admin.sales.returns.export', request()->query()) }}" class="btn btn-light-secondary">
                    <i class="ph ph-download-simple me-1"></i>
                    Export
                </a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>


        @include('admin.partials.alerts')

        <x-admin.table-card title="Return Requests">
            <x-slot:toolbar>
                <x-admin.filter-toolbar action="{{ route('admin.sales.returns.index') }}">
                    <div class="col-md-4">
                        <input aria-label="Search Order / Return ID / Customer" name="search"
                               class="form-control"
                               value="{{ request('search') }}"
                               placeholder="Search Order / Return ID / Customer">
                    </div>

                    <div class="col-md-3">
                        <select name="status" class="form-select" aria-label="Filter by Status">
                            <option value="">All Status</option>
                            @foreach (\App\Models\ReturnRequest::STATUSES as $value => $label)
                                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <x-slot:submit>
                        <button type="submit" class="btn btn-primary w-100">Search</button>
                    </x-slot:submit>
                </x-admin.filter-toolbar>
            </x-slot:toolbar>

            <x-slot:head>
                <th>#</th>
                <th>Return ID</th>
                <th>Order</th>
                <th>Customer</th>
                <th>Reason</th>
                <th>Refund</th>
                <th>Status</th>
                <th>Date</th>
                <th width="130">Action</th>
            </x-slot:head>

            @forelse ($returns as $return)
                <tr>

                    <td>{{ $return->id }}</td>

                    <td>#{{ $return->return_number }}</td>

                    <td>#{{ $return->order->order_number ?? '—' }}</td>

                    <td>{{ $return->user->name ?? '—' }}</td>

                    <td>{{ \Illuminate\Support\Str::limit($return->reason, 40) }}</td>

                    <td>₹{{ number_format((float) $return->refund_amount, 2) }}</td>

                    <td>
                        <x-admin.status-badge :status="$return->status" />
                    </td>

                    <td>{{ $return->created_at->inStoreTime()->format('d M Y') }}</td>

                    <td>

                        @adminroute('admin.sales.returns.show')<a href="{{ route('admin.sales.returns.show', $return) }}"
                           class="btn btn-sm btn-info" title="View Return" aria-label="View Return">
                            <i class="ph ph-eye"></i>
                        </a>@endadminroute

                    </td>

                </tr>
            @empty
                <tr>
                    <td colspan="9">
                        <x-admin.empty-state>No return requests found.</x-admin.empty-state>
                    </td>
                </tr>
            @endforelse

            <x-slot:pagination>
                {{ $returns->links() }}
            </x-slot:pagination>
        </x-admin.table-card>

    </main>

</x-admin-layout>
