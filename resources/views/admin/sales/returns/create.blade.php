<x-admin-layout title="Open a return">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Sales'], ['label' => 'Returns', 'url' => route('admin.sales.returns.index')], ['label' => 'Open']]" />
    <x-admin.page-header title="Open a return" subtitle="On behalf of a customer. The same rules apply as for a request by the customer." />
    @include('admin.partials.alerts')

    @if (! $order)
        <x-admin.table-card title="Find the delivered order">
            <x-slot:toolbar>
                <x-admin.filter-toolbar action="{{ route('admin.sales.returns.create') }}">
                    <div class="col-md-6"><input type="search" name="search" class="form-control" aria-label="Order number, customer name, email or phone" placeholder="Order number, customer name, email or phone" maxlength="100" value="{{ $search }}" autofocus></div>
                </x-admin.filter-toolbar>
            </x-slot:toolbar>
            <x-slot:head><th>Order</th><th>Customer</th><th>Delivered</th><th><span class="visually-hidden">Actions</span></th></x-slot:head>
            @forelse ($orders as $found)
                <tr><td>#{{ $found->order_number }}</td><td>{{ $found->user?->name }}</td><td>{{ $found->delivered_at?->inStoreTime()->format('d M Y') ?? 'Not recorded' }}</td><td class="text-end"><a class="btn btn-sm btn-light-secondary" href="{{ route('admin.sales.returns.create', ['order' => $found->id]) }}">Choose<span class="visually-hidden"> order {{ $found->order_number }}</span></a></td></tr>
            @empty
                <tr><td colspan="4"><x-admin.empty-state>{{ $search === '' ? 'Search for the customer or the order.' : 'No delivered order matches.' }}</x-admin.empty-state></td></tr>
            @endforelse
        </x-admin.table-card>
    @else
        <x-admin.form-card title="Order #{{ $order->order_number }} · {{ $order->user?->name }}" :action="route('admin.sales.returns.store', $order)" enctype="multipart/form-data">
            <div class="table-responsive"><table class="table align-middle">
                <thead><tr><th>Product</th><th>Bought</th><th>Can be returned</th><th>Units to return</th><th>Item note</th></tr></thead>
                <tbody>@foreach ($order->items as $item)
                    @php($rule = $eligibility[$item->id])
                    <tr>
                        <td>{{ $item->product_name }}<br><small class="text-muted">{{ $item->variant_sku }}</small></td><td>{{ $item->quantity }}</td>
                        <td>{{ $rule['units'] }}@if ($rule['blocked'])<br><small class="text-danger">{{ $rule['blocked'] }}</small>@elseif ($rule['until'])<br><small class="text-muted">until {{ $rule['until']->inStoreTime()->format('d M Y') }}</small>@endif</td>
                        <td><input type="number" class="form-control" style="max-width:7rem" name="lines[{{ $item->id }}][quantity]" min="0" max="{{ $rule['units'] }}" value="{{ old('lines.'.$item->id.'.quantity', 0) }}" aria-label="Units of {{ $item->product_name }} to return" @disabled($rule['units'] === 0)></td>
                        <td><input class="form-control" name="lines[{{ $item->id }}][reason]" maxlength="300" value="{{ old('lines.'.$item->id.'.reason') }}" aria-label="Note for {{ $item->product_name }}"></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            <div class="mb-3"><label for="reason" class="form-label">Reason the customer gave <span class="text-danger">*</span></label><textarea id="reason" name="reason" class="form-control @error('reason') is-invalid @enderror" rows="2" maxlength="1000" required>{{ old('reason') }}</textarea>@error('reason') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror</div>
            <div class="mb-3"><label for="photos" class="form-label">Photos from the customer</label><input id="photos" type="file" name="photos[]" class="form-control @error('photos') is-invalid @enderror @error('photos.*') is-invalid @enderror" accept="image/jpeg,image/png,image/webp" multiple aria-describedby="photos-help">@error('photos') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror @error('photos.*') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror<small id="photos-help" class="text-muted">Up to 4, JPEG, PNG or WebP, 4 MB each.</small></div>
            <div class="mb-3"><label for="internal_note" class="form-label">Internal note</label><textarea id="internal_note" name="internal_note" class="form-control" rows="2" maxlength="1000">{{ old('internal_note') }}</textarea></div>
            <div class="mb-3"><label for="customer_message" class="form-label">Message the customer sees on the order page</label><textarea id="customer_message" name="customer_message" class="form-control" rows="2" maxlength="500">{{ old('customer_message') }}</textarea></div>
            @admincan('returns.override')
            <div class="mb-3"><label for="override_reason" class="form-label">Exception to the return rules</label><input id="override_reason" name="override_reason" class="form-control @error('override_reason') is-invalid @enderror" maxlength="500" value="{{ old('override_reason') }}" aria-describedby="override-help">@error('override_reason') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror<small id="override-help" class="text-muted">Fill in only to accept an item the rules refuse. Your name and reason are recorded.</small></div>
            @endadmincan
            <x-slot:actions><a class="btn btn-light" href="{{ route('admin.sales.returns.create') }}">Choose another order</a><button type="submit" class="btn btn-primary">Open return</button></x-slot:actions>
        </x-admin.form-card>
    @endif
</main>
</x-admin-layout>
