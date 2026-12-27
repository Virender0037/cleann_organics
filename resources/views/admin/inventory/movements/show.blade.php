<x-admin-layout title="Stock of {{ $variant->product?->name }}">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Inventory'], ['label' => 'Stock movements', 'url' => route('admin.inventory.movements.index')], ['label' => $variant->sku ?: 'Variant '.$variant->id]]" />
    <x-admin.page-header title="Stock of {{ $variant->product?->name }}" />
    @include('admin.partials.alerts')

    <div class="row">
        <div class="col-lg-4">
            <section class="card"><div class="card-body"><h2 class="h5">In stock now</h2><p class="h2 mb-1">{{ number_format($variant->stock_quantity) }}</p><p class="mb-0 text-muted">SKU {{ $variant->sku ?: 'not set' }} · alert at {{ $variant->low_stock_quantity }}</p></div></section>
            @adminroute('admin.inventory.movements.adjust')
            <x-admin.form-card title="Adjust stock" :action="route('admin.inventory.movements.adjust', $variant)">
                <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <fieldset class="mb-3"><legend class="form-label h6">What happened</legend>
                    <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="direction" id="dir-add" value="add" @checked(old('direction', 'add') === 'add')><label class="form-check-label" for="dir-add">Add units</label></div>
                    <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="direction" id="dir-remove" value="remove" @checked(old('direction') === 'remove')><label class="form-check-label" for="dir-remove">Remove units</label></div>
                </fieldset>
                <div class="mb-3"><label for="quantity" class="form-label">Units</label><input id="quantity" type="number" name="quantity" min="1" max="1000000" step="1" class="form-control @error('quantity') is-invalid @enderror" value="{{ old('quantity') }}" required>@error('quantity') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror</div>
                <div class="mb-3"><label for="reason" class="form-label">Reason</label><select id="reason" name="reason" class="form-select" required>@foreach (\App\Http\Controllers\Admin\StockMovementController::REASONS as $key => $label)<option value="{{ $key }}" @selected(old('reason') === $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="mb-3"><label for="note" class="form-label">Note</label><input id="note" name="note" class="form-control @error('note') is-invalid @enderror" maxlength="300" value="{{ old('note') }}" required>@error('note') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror</div>
                <x-slot:actions><button type="submit" class="btn btn-primary">Record change</button></x-slot:actions>
            </x-admin.form-card>
            @endadminroute
        </div>
        <div class="col-lg-8">
            <x-admin.table-card title="History">
        <x-slot:head><th>When</th>@isset($variant)@else<th>Product</th>@endisset<th>What</th><th class="text-end">Before</th><th class="text-end">Change</th><th class="text-end">After</th><th>Reason</th><th>By</th></x-slot:head>
        @forelse ($movements as $movement)
            <tr>
                <td class="text-nowrap">{{ $movement->created_at->inStoreTime()->format('d M Y, g:i A') }}</td>
                @isset($variant)@else<td>@adminroute('admin.inventory.movements.show')<a href="{{ route('admin.inventory.movements.show', $movement->product_variant_id) }}">@endadminroute{{ $movement->product_name ?? 'Deleted product' }}@adminroute('admin.inventory.movements.show')</a>@endadminroute<br><small class="text-muted">{{ $movement->sku }}</small></td>@endisset
                <td>{{ $movement->typeLabel() }}@if ($movement->order)<br><small class="text-muted">#{{ $movement->order->order_number }}</small>@endif</td>
                <td class="text-end">{{ number_format($movement->quantity_before) }}</td>
                <td class="text-end"><strong>{{ $movement->change > 0 ? '+' : '−' }}{{ number_format(abs($movement->change)) }}</strong></td>
                <td class="text-end">{{ number_format($movement->quantity_after) }}</td>
                <td>{{ $movement->reason ?? '—' }}</td>
                <td>{{ $movement->actor_name }}</td>
            </tr>
        @empty
            <tr><td colspan="8"><x-admin.empty-state>No stock movements.</x-admin.empty-state></td></tr>
        @endforelse
        <x-slot:pagination>{{ $movements->links() }}</x-slot:pagination>
            </x-admin.table-card>
        </div>
    </div>
</main>
</x-admin-layout>
