{{-- Prices, stock, pictures and parcel size belong to variants; this is the overview, each row opens its editor. --}}
<div id="variants">
    <x-admin.table-card title="Variants, prices and stock">
        <x-slot:toolbar>
            <p class="ap-count">
                Price, MRP, stock, pictures, weight and parcel size are set per variant.
                @adminroute('admin.catalog.variants.create')<a href="{{ route('admin.catalog.variants.create', ['product_id' => $product->id]) }}">@endadminroute Add a variant @adminroute('admin.catalog.variants.create')</a>@endadminroute
            </p>
        </x-slot:toolbar>
        <x-slot:head>
            <th>Variant</th>
            <th>Price</th>
            <th>MRP</th>
            <th>Stock</th>
            <th>Weight and parcel</th>
            <th>Media</th>
            <th>Status</th>
            <th><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @forelse ($product->variants as $variant)
            <tr>
                <td>
                    <span class="ap-thumb">
                        <img src="{{ storage_image_url($variant->images->where('media_type', 'image')->sortByDesc('is_primary')->first()?->image, asset('images/placeholders/product.svg')) }}" width="48" height="48" alt="" loading="lazy">
                        <span><strong>{{ $variant->variant_name ?: ($variant->size ?: 'Default') }}</strong><small>{{ $variant->sku ?: 'No SKU' }}{{ $variant->is_default ? ' · Default' : '' }}</small></span>
                    </span>
                </td>
                <td class="text-nowrap">{{ $variant->headlinePrice() !== null ? '₹'.number_format((float) $variant->headlinePrice(), 2) : '—' }}{!! $variant->enable_tiered_pricing ? '<br><small class="text-muted">Bulk prices on</small>' : '' !!}</td>
                <td class="text-nowrap">{{ $variant->mrp_enabled && $variant->mrp ? '₹'.number_format((float) $variant->mrp, 2) : 'Not shown' }}</td>
                <td class="text-nowrap">
                    @if ($variant->stock_quantity == 0 || $variant->stock_status === 'out_of_stock')
                        <x-admin.status-badge status="out_of_stock" />
                    @elseif ($variant->stock_quantity <= $variant->low_stock_quantity)
                        <x-admin.status-badge status="low_stock" :label="$variant->stock_quantity.' left'" />
                    @else
                        {{ number_format($variant->stock_quantity) }}
                    @endif
                </td>
                <td>
                    {{ $variant->weight ? (float) $variant->weight.' kg' : 'No weight' }}<br>
                    <small class="text-muted">{{ $variant->length_cm && $variant->width_cm && $variant->height_cm ? (float) $variant->length_cm.' × '.(float) $variant->width_cm.' × '.(float) $variant->height_cm.' cm' : 'No parcel size' }}</small>
                </td>
                <td>{{ $variant->images->count() }}</td>
                <td><x-admin.status-badge :status="$variant->status" /></td>
                <td class="text-end">@adminroute('admin.catalog.variants.edit')<a href="{{ route('admin.catalog.variants.edit', $variant) }}" class="btn btn-sm btn-warning" title="Edit variant" aria-label="Edit variant {{ $variant->sku }}"><i class="ph ph-pencil-simple" aria-hidden="true"></i></a>@endadminroute</td>
            </tr>
        @empty
            <tr><td colspan="8"><x-admin.empty-state icon="ph ph-cube">This product has no variants, so customers cannot buy it yet. @adminroute('admin.catalog.variants.create')<a href="{{ route('admin.catalog.variants.create', ['product_id' => $product->id]) }}">@endadminroute Add the first one @adminroute('admin.catalog.variants.create')</a>@endadminroute.</x-admin.empty-state></td></tr>
        @endforelse
    </x-admin.table-card>
</div>
