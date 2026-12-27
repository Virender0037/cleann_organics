<x-admin-layout title="Payments Report">
<main id="ap-main" class="pc-container-edit admin-content-padded">

    <x-admin.breadcrumb :items="[['label' => 'Reports'], ['label' => 'Payments Report']]" />
    <x-admin.page-header title="Payments Report" subtitle="Payment transactions and collection totals for the selected period">
        <x-slot:actions>
            @adminroute('admin.reports.payments.export')<a href="{{ route('admin.reports.payments.export', request()->query()) }}" class="btn btn-light-secondary">
                <i class="ph ph-download-simple me-1"></i>Export
            </a>@endadminroute
        </x-slot:actions>
    </x-admin.page-header>


    @include('admin.partials.alerts')

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php $rupee = fn ($value) => '₹'.number_format((float) $value, 2); @endphp
    <div class="ap-kpis">
        <x-admin.kpi label="Collected" :value="$rupee($metrics['collected'])">Payments received, before refunds</x-admin.kpi>
        <x-admin.kpi label="Refunded" :value="$rupee($metrics['refunded'])">Paid back on these payments</x-admin.kpi>
        <x-admin.kpi label="Net" :value="$rupee($metrics['net'])">Collected minus processed refunds</x-admin.kpi>
        <x-admin.kpi label="Refunds waiting" :value="$rupee($metrics['refunds_waiting'])">Not taken off yet. {{ $rupee($metrics['refunds_failed']) }} failed</x-admin.kpi>
        <x-admin.kpi label="Pending" :value="$rupee($metrics['pending'])">Not received yet</x-admin.kpi>
        <x-admin.kpi label="Failed" :value="$rupee($metrics['failed'])">{{ number_format($metrics['failed_count']) }} {{ $metrics['failed_count'] === 1 ? 'payment' : 'payments' }}</x-admin.kpi>
    </div>

    <p class="text-muted small">Razorpay Test Mode payments are listed below but never counted in these totals: no real money moved. Dates are the day the payment record was made; for the day the money moved, see money in and out.</p>

    <x-admin.table-card title="Payment Transactions">
        <x-slot:toolbar>
            <x-admin.filter-toolbar action="{{ route('admin.reports.payments.index') }}">
                <div class="col-md-3">
                    <input aria-label="Txn ID / Order # / Customer" name="search" class="form-control" value="{{ request('search') }}"
                           placeholder="Txn ID / Order # / Customer">
                </div>

                <div class="col-md-2">
                    <input aria-label="From date" type="date" name="from" class="form-control" value="{{ request('from') }}">
                </div>

                <div class="col-md-2">
                    <input aria-label="To date" type="date" name="to" class="form-control" value="{{ request('to') }}">
                </div>

                <div class="col-md-2">
                    <select name="status" class="form-select" aria-label="Filter by Status">
                        <option value="">All Status</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>
                                {{ ucfirst($status) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-2">
                    <select name="payment_method" class="form-select" aria-label="Filter by Methods">
                        <option value="">All Methods</option>
                        @foreach ($paymentMethods as $method)
                            <option value="{{ $method }}" @selected(request('payment_method') === $method)>
                                {{ ucwords(str_replace('_', ' ', $method)) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <x-slot:submit>
                    <button type="submit" class="btn btn-primary w-100">Search</button>
                </x-slot:submit>
            </x-admin.filter-toolbar>
        </x-slot:toolbar>

        <x-slot:head>
            <th>Order #</th>
            <th>Transaction ID</th>
            <th>Customer</th>
            <th>Method</th>
            <th class="text-end">Amount</th>
            <th class="text-end">Refunded</th>
            <th>Status</th>
            <th>Paid At</th>
            <th>Date</th>
        </x-slot:head>

        @forelse ($payments as $payment)
            <tr>
                <td>#{{ $payment->order->order_number ?? '—' }}</td>
                <td>{{ $payment->transaction_id ?? '—' }}</td>
                <td>
                    {{ $payment->order->user->name ?? '—' }}
                    <div class="text-muted small">{{ $payment->order->user->email ?? '' }}</div>
                </td>
                <td>{{ ucwords(str_replace('_', ' ', (string) $payment->payment_method)) }}</td>
                <td class="text-end">₹{{ number_format((float) $payment->amount, 2) }}</td>
                <td class="text-end">{{ $payment->refundedPaise() > 0 ? \App\Support\Money::show($payment->refundedPaise()) : '—' }}</td>
                <td><x-admin.status-badge :status="$payment->status" /> <x-admin.test-payment-badge :payment="$payment" /></td>
                <td>{{ $payment->paid_at?->inStoreTime()->format('d M Y H:i') ?? '—' }}</td>
                <td>{{ $payment->created_at->inStoreTime()->format('d M Y') }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="9">
                    <x-admin.empty-state>No payments found for this period.</x-admin.empty-state>
                </td>
            </tr>
        @endforelse

        <x-slot:pagination>
            {{ $payments->links() }}
        </x-slot:pagination>
    </x-admin.table-card>

</main>
</x-admin-layout>
