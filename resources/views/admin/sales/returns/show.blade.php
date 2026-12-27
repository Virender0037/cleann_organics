<x-admin-layout title="Return #{{ $return->return_number }}">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Sales'], ['label' => 'Returns', 'url' => route('admin.sales.returns.index')], ['label' => $return->return_number]]" />
    <x-admin.page-header title="Return #{{ $return->return_number }}" />
    @include('admin.partials.alerts')

    @php($open = in_array($return->status, ['requested', 'under_review'], true))
    <div class="row">
        <div class="col-lg-8">
            <x-admin.table-card title="Items">
                <x-slot:head><th>Product</th><th>SKU</th><th>Returned</th><th>Accepted</th><th>Back in stock</th><th class="text-end">Refund</th></x-slot:head>
                @forelse ($return->items as $item)
                    <tr>
                        <td><strong>{{ $item->orderItem->product_name ?? '—' }}</strong>@if ($item->reason)<br><small class="text-muted">{{ $item->reason }}</small>@endif @if ($item->condition_note)<br><small class="text-muted">Inspection: {{ $item->condition_note }}</small>@endif</td>
                        <td>{{ $item->orderItem->variant_sku ?? '—' }}</td><td>{{ $item->quantity }}</td><td>{{ $item->accepted_quantity ?? '—' }}</td><td>{{ $item->restocked_quantity ?? '—' }}</td>
                        <td class="text-end">₹{{ number_format((float) $item->refund_amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-admin.empty-state>No items on this return.</x-admin.empty-state></td></tr>
                @endforelse
            </x-admin.table-card>

            <section class="card"><div class="card-body">
                <h2 class="h5">Reason</h2>
                <p>{{ $return->reason }}</p>
                @if ($return->evidence->isNotEmpty())
                    <h3 class="h6">Photos</h3>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach ($return->evidence as $photo)
                            <a href="{{ route('admin.sales.returns.evidence', [$return, $photo]) }}" target="_blank" rel="noopener"><img src="{{ route('admin.sales.returns.evidence', [$return, $photo]) }}" alt="Photo {{ $loop->iteration }} from the customer" width="120" height="120" style="object-fit:cover" class="rounded border" loading="lazy"></a>
                        @endforeach
                    </div>
                @endif
                @if ($return->admin_note)<h3 class="h6 mt-3">Internal note</h3><p class="mb-0">{{ $return->admin_note }}</p>@endif
                @if ($return->override_reason)<h3 class="h6 mt-3">Exception to the return rules</h3><p class="mb-0">{{ $return->override_reason }} ({{ $return->created_by_name }})</p>@endif
            </div></section>

            @if ($return->status === 'received')
                @adminroute('admin.sales.returns.inspect')
                <x-admin.form-card title="Inspect the items" :action="route('admin.sales.returns.inspect', $return)">
                    <div class="table-responsive"><table class="table align-middle">
                        <thead><tr><th>Product</th><th>Returned</th><th>Accepted for refund</th><th>Fit for sale again</th><th>Note</th></tr></thead>
                        <tbody>@foreach ($return->items as $item)<tr>
                            <td>{{ $item->orderItem->product_name ?? 'Item' }}</td><td>{{ $item->quantity }}</td>
                            <td><input type="number" class="form-control" style="max-width:6rem" min="0" max="{{ $item->quantity }}" name="items[{{ $item->id }}][accepted]" value="{{ old('items.'.$item->id.'.accepted') }}" required aria-label="Accepted units of {{ $item->orderItem->product_name ?? 'item' }}"></td>
                            <td><input type="number" class="form-control" style="max-width:6rem" min="0" max="{{ $item->quantity }}" name="items[{{ $item->id }}][restock]" value="{{ old('items.'.$item->id.'.restock') }}" required aria-label="Units of {{ $item->orderItem->product_name ?? 'item' }} back in stock"></td>
                            <td><input class="form-control" maxlength="500" name="items[{{ $item->id }}][note]" value="{{ old('items.'.$item->id.'.note') }}" aria-label="Condition of {{ $item->orderItem->product_name ?? 'item' }}"></td>
                        </tr>@endforeach</tbody>
                    </table></div>
                    <div class="mb-3"><label for="inspection_note" class="form-label">Inspection note</label><textarea id="inspection_note" name="inspection_note" class="form-control" rows="2" maxlength="1000">{{ old('inspection_note') }}</textarea></div>
                    <x-slot:actions><button type="submit" class="btn btn-primary">Save inspection</button></x-slot:actions>
                </x-admin.form-card>
                @endadminroute
            @endif
        </div>

        <div class="col-lg-4">
            <section class="card"><div class="card-body">
                <h2 class="h5">Summary</h2>
                <dl class="mb-0">
                    <dt>Status</dt><dd><x-admin.status-badge :status="$return->status" :label="$return->statusLabel()" /></dd>
                    <dt>Order</dt><dd>#{{ $return->order->order_number ?? '—' }}</dd>
                    <dt>Customer</dt><dd>{{ $return->user->name ?? '—' }}<br><small>{{ $return->user->email ?? '' }} {{ $return->user->phone ?? '' }}</small></dd>
                    <dt>Opened</dt><dd>{{ $return->created_at->inStoreTime()->format('d M Y, g:i A') }}{{ $return->requested_by_type === 'staff' ? ' by '.$return->created_by_name.' (staff)' : ' by the customer' }}</dd>
                    @if ($return->decider_name)<dt>Decided by</dt><dd>{{ $return->decider_name }}</dd>@endif
                    <dt>Refund amount</dt><dd>₹{{ number_format((float) $return->refund_amount, 2) }}</dd>
                    @if ($return->inspected_at)<dt>Inspected</dt><dd>{{ $return->inspected_at->inStoreTime()->format('d M Y, g:i A') }} by {{ $return->inspector_name }}{{ $return->inspection_note ? ': '.$return->inspection_note : '' }}</dd>@endif
                </dl>
            </div></section>

            @if ($open)
                @adminroute('admin.sales.returns.status')
                <section class="card"><div class="card-body">
                    <h2 class="h5">Decide</h2>
                    <form action="{{ route('admin.sales.returns.status', $return) }}" method="POST" class="mb-3">@csrf @method('PATCH')<input type="hidden" name="status" value="approved"><button type="submit" class="btn btn-success">Approve return</button></form>
                    <form action="{{ route('admin.sales.returns.status', $return) }}" method="POST">@csrf @method('PATCH')<input type="hidden" name="status" value="rejected">
                        <label for="note" class="form-label">Or reject, with a reason for the customer</label>
                        <textarea id="note" name="note" class="form-control @error('note') is-invalid @enderror mb-2" rows="2" maxlength="500" required>{{ old('note') }}</textarea>
                        @error('note') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                        <button type="submit" class="btn btn-light-secondary">Reject return</button>
                    </form>
                </div></section>
                @endadminroute
                @if ($return->status === 'requested')@adminroute('admin.sales.returns.review')<form method="POST" action="{{ route('admin.sales.returns.review', $return) }}" class="mb-3">@csrf<button type="submit" class="btn btn-light-secondary">Mark as under review</button></form>@endadminroute @endif
            @endif

            <section class="card"><div class="card-body">
                <h2 class="h5">Way back <small class="text-muted">recorded by hand</small></h2>
                <p class="ap-note">NimbusPost reverse pickup is not connected. Arrange the pickup yourself and record it here.</p>
                <dl>
                    <dt>Courier</dt><dd>{{ $return->courier_name ?? 'Not recorded' }}</dd>
                    <dt>Reference</dt><dd>{{ $return->courier_reference ?? 'Not recorded' }}</dd>
                    <dt>Pickup date</dt><dd>{{ $return->pickup_date?->format('d M Y') ?? 'Not recorded' }}</dd>
                </dl>
                @if (in_array($return->status, ['approved', 'pickup_pending', 'picked_up', 'in_transit'], true))
                    @adminroute('admin.sales.returns.logistics')
                    @php($steps = array_slice(\App\Models\ReturnRequest::LOGISTICS, max(1, array_search($return->status, \App\Models\ReturnRequest::LOGISTICS, true))))
                    <form method="POST" action="{{ route('admin.sales.returns.logistics', $return) }}">@csrf
                        <div class="mb-2"><label for="step" class="form-label">Where is the parcel</label><select id="step" name="status" class="form-select">@foreach ($steps as $step)<option value="{{ $step }}">{{ \App\Models\ReturnRequest::STATUSES[$step] }}</option>@endforeach</select></div>
                        <div class="mb-2"><label for="courier_name" class="form-label">Courier</label><input id="courier_name" name="courier_name" class="form-control" maxlength="100" value="{{ old('courier_name', $return->courier_name) }}"></div>
                        <div class="mb-2"><label for="courier_reference" class="form-label">Reference</label><input id="courier_reference" name="courier_reference" class="form-control" maxlength="100" value="{{ old('courier_reference', $return->courier_reference) }}"></div>
                        <div class="mb-3"><label for="pickup_date" class="form-label">Pickup date</label><input id="pickup_date" type="date" name="pickup_date" class="form-control" value="{{ old('pickup_date', $return->pickup_date?->format('Y-m-d')) }}"></div>
                        <button type="submit" class="btn btn-primary">Save</button>
                    </form>
                    @endadminroute
                @endif
            </div></section>

            @if ($return->status === 'quality_inspection')
                <section class="card"><div class="card-body"><h2 class="h5">Next</h2>
                    @if ((float) $return->refund_amount > 0)@adminroute('admin.sales.returns.refund')<form method="POST" action="{{ route('admin.sales.returns.refund', $return) }}" class="mb-2">@csrf<button type="submit" class="btn btn-primary">Request the refund of ₹{{ number_format((float) $return->refund_amount, 2) }}</button></form>@endadminroute @endif
                    @adminroute('admin.sales.returns.close')<form method="POST" action="{{ route('admin.sales.returns.close', $return) }}" data-confirm-button="Close return" data-confirm="Close this return without a refund?">@csrf<button type="submit" class="btn btn-light-secondary">Close without a refund</button></form>@endadminroute
                </div></section>
            @elseif ($return->status === 'refunded')
                @adminroute('admin.sales.returns.close')<form method="POST" action="{{ route('admin.sales.returns.close', $return) }}">@csrf<button type="submit" class="btn btn-light-secondary">Close return</button></form>@endadminroute
            @endif
            @foreach ($return->refunds as $refund)
                <section class="card"><div class="card-body"><h2 class="h5">Refund</h2><p>{{ \App\Support\Money::show($refund->amount_paise) }} · {{ $refund->statusLabel() }}</p>@adminroute('admin.sales.refunds.show')<a class="btn btn-light-secondary" href="{{ route('admin.sales.refunds.show', $refund) }}">Open refund</a>@endadminroute</div></section>
            @endforeach
        </div>
    </div>
</main>
</x-admin-layout>
