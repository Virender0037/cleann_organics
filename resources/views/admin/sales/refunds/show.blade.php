<x-admin-layout title="Refund {{ $refund->refund_number }}">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Sales'], ['label' => 'Refunds', 'url' => route('admin.sales.refunds.index')], ['label' => $refund->refund_number]]" />
    <x-admin.page-header title="Refund {{ $refund->refund_number }}" />
    @include('admin.partials.alerts')

    @if ($refund->is_test)<div class="alert alert-info" role="note">This payment was made in Razorpay Test Mode. No real money is involved and the refund is not counted anywhere.</div>@endif
    <div class="row">
        <div class="col-lg-7">
            <section class="card"><div class="card-body">
                <dl class="ap-facts">
                    <div><dt>Amount</dt><dd><strong>{{ \App\Support\Money::show($refund->amount_paise) }}</strong> of {{ $refund->is_duplicate_payment ? 'an extra payment' : '₹'.number_format((float) $refund->payment->amount, 2).' paid' }}</dd></div>
                    <div><dt>Status</dt><dd><x-admin.status-badge :status="$refund->status" :label="$refund->statusLabel()" :map="['pending_approval' => 'warning', 'processing' => 'info', 'processed' => 'success']" />@if ($refund->failure_reason)<small>{{ $refund->failure_reason }}</small>@endif</dd></div>
                    <div><dt>Order</dt><dd>@adminroute('admin.sales.orders.show')<a href="{{ route('admin.sales.orders.show', $refund->order) }}">@endadminroute #{{ $refund->order->order_number }} @adminroute('admin.sales.orders.show')</a>@endadminroute · {{ $refund->order->user?->name }}</dd></div>
                    <div><dt>Why</dt><dd>{{ \App\Models\Refund::SOURCES[$refund->source] ?? $refund->source }}<small>{{ $refund->reason }}</small></dd></div>
                    <div><dt>How it goes back</dt><dd>{{ $refund->channel === 'razorpay' ? 'Through Razorpay, to the original payment' : 'Paid by hand' }}</dd></div>
                    @if ($refund->gateway_payment_id)<div><dt>Razorpay payment</dt><dd class="text-break">{{ $refund->gateway_payment_id }}</dd></div>@endif
                    @if ($refund->gateway_refund_id)<div><dt>Razorpay refund</dt><dd class="text-break">{{ $refund->gateway_refund_id }}</dd></div>@endif
                    @if ($refund->payout_reference)<div><dt>Payout reference</dt><dd>{{ $refund->payout_reference }} ({{ \App\Http\Controllers\Admin\RefundController::PAYOUT_METHODS[$refund->payout_method] ?? $refund->payout_method }})</dd></div>@endif
                    <div><dt>Requested by</dt><dd>{{ $refund->requested_by_name }}</dd></div>
                    @if ($refund->approved_by_name)<div><dt>Approved by</dt><dd>{{ $refund->approved_by_name }}</dd></div>@endif
                    @if ($refund->processed_by_name)<div><dt>Processed by</dt><dd>{{ $refund->processed_by_name }}</dd></div>@endif
                </dl>
            </div></section>
            <x-admin.table-card title="History">
                <x-slot:head><th>When</th><th>Who</th><th>What</th><th>Details</th></x-slot:head>
                @foreach ($refund->events as $event)
                    <tr><td class="text-nowrap">{{ $event->created_at->inStoreTime()->format('d M Y, g:i A') }}</td><td>{{ $event->actor_name }}</td><td>{{ ucfirst(str_replace('_', ' ', $event->event)) }}</td><td>{{ $event->note ?? '—' }}</td></tr>
                @endforeach
            </x-admin.table-card>
        </div>
        <div class="col-lg-5">
            @if ($refund->status === 'pending_approval')
                @adminroute('admin.sales.refunds.approve')
                @if ($policies->on('refund_second_person') && (int) $refund->requested_by === auth()->id())
                    <section class="card"><div class="card-body"><h2 class="h5">Approve</h2><p class="mb-0">You requested this refund, so someone else has to approve it (Settings → Order policies).</p></div></section>
                @else
                <x-admin.form-card title="Approve" :action="route('admin.sales.refunds.approve', $refund)">
                    <p>Approving does not send money yet.</p>
                    @include('admin.administration.users._confirm', ['id' => 'approve'])
                    <x-slot:actions><button type="submit" class="btn btn-primary">Approve refund</button></x-slot:actions>
                </x-admin.form-card>
                @endif
                @endadminroute
            @elseif ($refund->status === 'approved' && $refund->channel === 'razorpay')
                @adminroute('admin.sales.refunds.send')
                @if ($policies->on('razorpay_refunds'))
                <x-admin.form-card title="Send through Razorpay" :action="route('admin.sales.refunds.send', $refund)">
                    <p>{{ \App\Support\Money::show($refund->amount_paise) }} goes back to the customer's original payment. This cannot be undone.</p>
                    @include('admin.administration.users._confirm', ['id' => 'send'])
                    <x-slot:actions><button type="submit" class="btn btn-danger">Send {{ \App\Support\Money::show($refund->amount_paise) }}</button></x-slot:actions>
                </x-admin.form-card>
                @else
                <section class="card"><div class="card-body"><h2 class="h5">Send through Razorpay</h2><p class="mb-0">Sending refunds is switched off in Settings → Order policies. A refund made in the Razorpay Dashboard is recorded here automatically once the webhook includes <code>refund.processed</code>.</p></div></section>
                @endif
                @endadminroute
            @elseif ($refund->status === 'approved')
                @adminroute('admin.sales.refunds.payout')
                <x-admin.form-card title="Record the payout" :action="route('admin.sales.refunds.payout', $refund)">
                    <p>Pay the customer {{ \App\Support\Money::show($refund->amount_paise) }} first. Then record it here: this page sends no money.</p>
                    <div class="mb-3">
                        <label for="payout_method" class="form-label">Paid by</label>
                        <select id="payout_method" name="payout_method" class="form-select">@foreach (\App\Http\Controllers\Admin\RefundController::PAYOUT_METHODS as $key => $label)<option value="{{ $key }}" @selected(old('payout_method') === $key)>{{ $label }}</option>@endforeach</select>
                    </div>
                    <div class="mb-3">
                        <label for="payout_reference" class="form-label">Reference (UTR, transaction or voucher number)</label>
                        <input id="payout_reference" name="payout_reference" class="form-control @error('payout_reference') is-invalid @enderror" value="{{ old('payout_reference') }}" maxlength="100" required>
                        @error('payout_reference') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                    </div>
                    @include('admin.administration.users._confirm', ['id' => 'payout'])
                    <x-slot:actions><button type="submit" class="btn btn-primary">Record payout</button></x-slot:actions>
                </x-admin.form-card>
                @endadminroute
            @elseif ($refund->status === 'processing')
                <section class="card"><div class="card-body">
                    <h2 class="h5">{{ $refund->outcome_unknown ? 'Razorpay has not confirmed yet' : 'Razorpay is processing it' }}</h2>
                    <p>{{ $refund->outcome_unknown ? 'The refund may or may not have been made. Do not refund the customer another way until this is settled.' : 'The result arrives by itself. You can also ask now.' }}</p>
                    @adminroute('admin.sales.refunds.check')<form method="POST" action="{{ route('admin.sales.refunds.check', $refund) }}">@csrf<button type="submit" class="btn btn-primary">Check with Razorpay</button></form>@endadminroute
                    <p class="ap-note">Checking only reads. It sends nothing.</p>
                </div></section>
            @endif
            @if (in_array($refund->status, ['pending_approval', 'approved', 'failed'], true))
                @adminroute('admin.sales.refunds.reject')
                <x-admin.form-card :title="$refund->status === 'failed' ? 'Close this refund' : 'Reject'" :action="route('admin.sales.refunds.reject', $refund)">
                    <div class="mb-3">
                        <label for="note" class="form-label">Reason</label>
                        <textarea id="note" name="note" class="form-control @error('note') is-invalid @enderror" rows="2" maxlength="500" required>{{ old('note') }}</textarea>
                        @error('note') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                    </div>
                    @include('admin.administration.users._confirm', ['id' => 'reject'])
                    <x-slot:actions><button type="submit" class="btn btn-light-secondary">{{ $refund->status === 'failed' ? 'Close' : 'Reject refund' }}</button></x-slot:actions>
                </x-admin.form-card>
                @endadminroute
            @endif
        </div>
    </div>
</main>
</x-admin-layout>
