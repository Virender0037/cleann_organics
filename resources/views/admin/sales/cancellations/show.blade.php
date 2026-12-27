<x-admin-layout title="Cancel order #{{ $cancellation->order->order_number }}">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Sales'], ['label' => 'Cancellations', 'url' => route('admin.sales.cancellations.index')], ['label' => '#'.$cancellation->order->order_number]]" />
    <x-admin.page-header title="Cancel order #{{ $cancellation->order->order_number }}" />
    @include('admin.partials.alerts')

    @php($order = $cancellation->order)
    @php($paid = $order->payment?->status === 'paid')
    <div class="row">
        <div class="col-lg-7">
            <section class="card"><div class="card-body">
                <h2 class="h5">Request</h2>
                <dl class="ap-facts">
                    <div><dt>Status</dt><dd><x-admin.status-badge :status="$cancellation->status" :label="$cancellation->status === 'processing' ? 'Waiting for the courier' : null" :map="['processing' => 'warning']" /></dd></div>
                    <div><dt>What</dt><dd>{{ $cancellation->scope === 'partial' ? 'Some items' : 'The whole order' }}</dd></div>
                    <div><dt>Asked by</dt><dd>{{ $cancellation->requested_by_type === 'staff' ? $cancellation->requester_name.' (staff)' : 'The customer' }}<small>{{ $cancellation->created_at->inStoreTime()->format('d M Y, g:i A') }}</small></dd></div>
                    <div><dt>Reason</dt><dd>{{ $cancellation->reason }}</dd></div>
                    @if ($cancellation->decided_at)<div><dt>Decided by</dt><dd>{{ $cancellation->decider_name }}<small>{{ $cancellation->decided_at->inStoreTime()->format('d M Y, g:i A') }}</small></dd></div>@endif
                    @if ($cancellation->decision_note)<div><dt>Note</dt><dd>{{ $cancellation->decision_note }}</dd></div>@endif
                    @if ($cancellation->shipment)<div><dt>Courier shipment</dt><dd>{{ $cancellation->shipment->awb_number }} · {{ $cancellation->shipment->adminStatusLabel() }}<small>{{ ['asked' => 'NimbusPost was asked to cancel it', 'unknown' => 'NimbusPost did not confirm', 'refused' => 'NimbusPost refused', 'confirmed' => 'NimbusPost confirmed the cancellation'][$cancellation->courier_state] ?? '' }}</small></dd></div>@endif
                </dl>
            </div></section>

            <x-admin.table-card :title="$cancellation->scope === 'partial' ? 'Items to cancel' : 'Items on the order'">
                <x-slot:head><th>Product</th><th>SKU</th><th>Units</th><th class="text-end">Value after discount</th></x-slot:head>
                @if ($cancellation->scope === 'partial')
                    @foreach ($cancellation->items as $line)
                        <tr><td>{{ $line->orderItem->product_name }}</td><td>{{ $line->orderItem->variant_sku }}</td><td>{{ $line->quantity }}</td><td class="text-end">{{ \App\Support\Money::show($line->net_paise) }}</td></tr>
                    @endforeach
                @else
                    @foreach ($order->items as $item)
                        <tr><td>{{ $item->product_name }}</td><td>{{ $item->variant_sku }}</td><td>{{ $item->quantity }}</td><td class="text-end">₹{{ number_format((float) $item->total_price, 2) }}</td></tr>
                    @endforeach
                @endif
            </x-admin.table-card>
        </div>

        <div class="col-lg-5">
            @if ($cancellation->status === 'requested')
                @adminroute('admin.sales.cancellations.approve')
                <section class="card"><div class="card-body">
                    <h2 class="h5">Approve</h2>
                    <ul>
                        <li>{{ $cancellation->scope === 'partial' ? 'These items are taken off the order.' : 'The order is cancelled.' }}</li>
                        <li>The units go back into stock.</li>
                        <li>{{ $paid ? 'A refund request is opened. No money is sent until it is approved.' : 'No payment was received, so there is nothing to refund.' }}</li>
                        @if ($cancellation->scope === 'partial')<li>The shipping charge stays as it is.</li>@endif
                        @if ($order->activeShipment)<li>NimbusPost is asked to cancel shipment {{ $order->activeShipment->awb_number }} first. If it refuses, nothing changes.</li>@endif
                    </ul>
                    <form method="POST" action="{{ route('admin.sales.cancellations.approve', $cancellation) }}" data-confirm-button="Yes, cancel it" data-confirm="Cancel {{ $cancellation->scope === 'partial' ? 'these items' : 'this order' }}? This cannot be undone.">@csrf<button type="submit" class="btn btn-danger">Approve and cancel</button></form>
                </div></section>
                @endadminroute
                @adminroute('admin.sales.cancellations.reject')
                <x-admin.form-card title="Reject" :action="route('admin.sales.cancellations.reject', $cancellation)">
                    <div class="mb-3">
                        <label for="note" class="form-label">Reason, shown to the customer</label>
                        <textarea id="note" name="note" class="form-control @error('note') is-invalid @enderror" rows="3" maxlength="500" required>{{ old('note') }}</textarea>
                        @error('note') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                    </div>
                    <x-slot:actions><button type="submit" class="btn btn-light-secondary">Reject request</button></x-slot:actions>
                </x-admin.form-card>
                @endadminroute
            @elseif ($cancellation->status === 'processing')
                <section class="card"><div class="card-body">
                    <h2 class="h5">Waiting for NimbusPost</h2>
                    <p>NimbusPost was asked to cancel the shipment, but its answer did not arrive. The order is not cancelled yet and cannot be shipped meanwhile.</p>
                    @adminroute('admin.sales.cancellations.recover')<form method="POST" action="{{ route('admin.sales.cancellations.recover', $cancellation) }}">@csrf<button type="submit" class="btn btn-primary">Check with NimbusPost</button></form>@endadminroute
                </div></section>
            @endif
            @foreach ($cancellation->refunds as $refund)
                <section class="card"><div class="card-body">
                    <h2 class="h5">Refund</h2>
                    <p>{{ \App\Support\Money::show($refund->amount_paise) }} · {{ $refund->statusLabel() }}</p>
                    @adminroute('admin.sales.refunds.show')<a class="btn btn-light-secondary" href="{{ route('admin.sales.refunds.show', $refund) }}">Open refund {{ $refund->refund_number }}</a>@endadminroute
                </div></section>
            @endforeach
            @adminroute('admin.sales.orders.show')<a class="btn btn-light-secondary" href="{{ route('admin.sales.orders.show', $order) }}">Open the order</a>@endadminroute
        </div>
    </div>
</main>
</x-admin-layout>
