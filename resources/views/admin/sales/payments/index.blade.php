<x-admin-layout title="Payments">

    <main id="ap-main" class="pc-container-edit">

        <x-admin.breadcrumb :items="[['label' => 'Sales'], ['label' => 'Payments']]" />
        <x-admin.page-header title="Payments" subtitle="Manage customer payment transactions">
            <x-slot:actions>
                @adminroute('admin.sales.payments.export')<a href="{{ route('admin.sales.payments.export', request()->query()) }}" class="btn btn-light-secondary">
                    <i class="ph ph-download-simple me-1"></i>
                    Export Payments
                </a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>


        @include('admin.partials.alerts')

        <x-admin.table-card title="Payment Transactions">
            <x-slot:toolbar>
                <x-admin.filter-toolbar action="{{ route('admin.sales.payments.index') }}">
                    <div class="col-md-4">
                        <input aria-label="Search Order / Customer / Transaction"
                            type="text"
                            name="search"
                            class="form-control"
                            value="{{ request('search') }}"
                            placeholder="Search Order / Customer / Transaction">
                    </div>

                    <div class="col-md-3">
                        <select name="payment_method" class="form-select" aria-label="Filter by Payment Methods">
                            <option value="">All Payment Methods</option>
                            <option value="upi" @selected(request('payment_method') === 'upi')>UPI (legacy)</option>
                            <option value="manual_upi" @selected(request('payment_method') === 'manual_upi')>Manual UPI (legacy)</option>
                            <option value="cod" @selected(request('payment_method') === 'cod')>COD</option>
                            <option value="razorpay" @selected(request('payment_method') === 'razorpay')>Razorpay</option>
                            <option value="bank_transfer" @selected(request('payment_method') === 'bank_transfer')>Bank Transfer</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <select name="status" class="form-select" aria-label="Filter by Status">
                            <option value="">All Status</option>
                            <option value="paid" @selected(request('status') === 'paid')>Paid</option>
                            <option value="pending" @selected(request('status') === 'pending')>Pending</option>
                            <option value="failed" @selected(request('status') === 'failed')>Failed</option>
                            <option value="rejected" @selected(request('status') === 'rejected')>Rejected</option>
                            <option value="refunded" @selected(request('status') === 'refunded')>Refunded</option>
                        </select>
                    </div>

                    <x-slot:submit>
                        <button type="submit" class="btn btn-primary w-100">Search</button>
                    </x-slot:submit>
                </x-admin.filter-toolbar>
            </x-slot:toolbar>

            <x-slot:head>
                <th>#</th>
                <th>Order</th>
                <th>Customer</th>
                <th>Transaction ID</th>
                <th>Method</th>
                <th>Amount</th>
                <th>Status</th>
                <th>Paid On</th>
                <th width="120">Action</th>
            </x-slot:head>

            @forelse ($payments as $payment)
                <tr>

                    <td>{{ $payment->id }}</td>

                    <td>
                        <strong>#{{ $payment->order->order_number ?? '—' }}</strong>
                    </td>

                    <td>
                        {{ $payment->order->user->name ?? '—' }}
                        <br>
                        <small class="text-muted">
                            {{ $payment->order->user->email ?? '' }}
                        </small>
                    </td>

                    <td>
                        {{ $payment->transaction_id ?? $payment->gateway_payment_id ?? $payment->upi_reference ?? '—' }}
                    </td>

                    <td>
                        <span class="badge bg-info text-dark">
                            {{ match ($payment->payment_method) { 'manual_upi' => 'MANUAL UPI (LEGACY)', 'upi' => 'UPI (LEGACY)', default => strtoupper(str_replace('_', ' ', $payment->payment_method)) } }}
                        </span>
                        @if (! empty($payment->meta['duplicate_captures']))
                            <span class="badge bg-danger" title="Extra Razorpay payment captured — review for refund">Duplicate payment</span>
                        @endif
                    </td>

                    <td>
                        ₹{{ number_format((float) $payment->amount, 2) }}
                    </td>

                    <td>
                        <x-admin.status-badge :status="$payment->status" /> <x-admin.test-payment-badge :payment="$payment" />
                    </td>

                    <td>
                        @if ($payment->paid_at)
                            {{ $payment->paid_at->inStoreTime()->format('d M Y') }}
                            <br>
                            <small class="text-muted">{{ $payment->paid_at->inStoreTime()->format('h:i A') }}</small>
                        @else
                            --
                        @endif
                    </td>

                    <td>

                        @adminroute('admin.sales.payments.show')<a href="{{ route('admin.sales.payments.show', $payment) }}"
                        class="btn btn-info btn-sm"
                        title="View Payment" aria-label="View Payment">
                            <i class="ph ph-eye"></i>
                        </a>@endadminroute

                        @if ($payment->order)
                            @adminroute('admin.sales.orders.print')<a href="{{ route('admin.sales.orders.print', [$payment->order, 'auto' => 1]) }}" target="_blank" rel="noopener" class="btn btn-success btn-sm" title="Print receipt" aria-label="Print receipt for order {{ $payment->order->order_number }}">
                                <i class="ph ph-printer"></i>
                            </a>@endadminroute
                        @endif

                    </td>

                </tr>
            @empty
                <tr>
                    <td colspan="9">
                        <x-admin.empty-state>No payments found.</x-admin.empty-state>
                    </td>
                </tr>
            @endforelse

            <x-slot:pagination>
                {{ $payments->links() }}
            </x-slot:pagination>
        </x-admin.table-card>

    </main>

</x-admin-layout>
