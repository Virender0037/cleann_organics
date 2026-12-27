<x-admin-layout title="Products">
<main id="ap-main" class="pc-container-edit">

    <x-admin.breadcrumb :items="[['label' => 'Catalog'], ['label' => 'Products']]" />
    <x-admin.page-header title="Products" subtitle="Manage product catalog">
        <x-slot:actions>
            @adminroute('admin.catalog.products.import')<a href="{{ route('admin.catalog.products.import') }}" class="btn btn-light-primary me-2">
                <i class="ph ph-upload-simple me-1"></i>
                Import
            </a>@endadminroute

            @adminroute('admin.catalog.products.export')<a href="{{ route('admin.catalog.products.export', request()->query()) }}" class="btn btn-light-secondary me-2">
                <i class="ph ph-download-simple me-1"></i>
                Export
            </a>@endadminroute

            @adminroute('admin.catalog.products.create')<a href="{{ route('admin.catalog.products.create') }}"
            class="btn btn-primary">
                <i class="ph ph-plus"></i>
                Add Product
            </a>@endadminroute
        </x-slot:actions>
    </x-admin.page-header>


    @include('admin.partials.alerts')

    <x-admin.table-card title="Product list">
        <x-slot:toolbar>
            <x-admin.filter-toolbar action="{{ route('admin.catalog.products.index') }}">
                <div class="ap-filters__search">
                    <label for="f-search">Search</label>
                    <input type="search" id="f-search" name="search" class="form-control" value="{{ is_string(request('search')) ? request('search') : '' }}" placeholder="Product name or SKU">
                </div>
                <div>
                    <label for="f-category">Category</label>
                    <select id="f-category" name="category" class="form-select">
                        <option value="">All</option>
                        @foreach ($categories as $category)<option value="{{ $category->id }}" @selected((string) $category->id === request('category'))>{{ $category->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="f-status">Status</label>
                    <select id="f-status" name="status" class="form-select">
                        <option value="">All</option>
                        @foreach (['active' => 'Active', 'draft' => 'Draft', 'inactive' => 'Inactive'] as $value => $text)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $text }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="f-stock">Stock</label>
                    <select id="f-stock" name="stock" class="form-select">
                        <option value="">All</option>
                        @foreach (['in' => 'In stock', 'low' => 'Has low stock', 'out' => 'Has a sold-out variant', 'none' => 'No variants yet'] as $value => $text)<option value="{{ $value }}" @selected(request('stock') === $value)>{{ $text }}</option>@endforeach
                    </select>
                </div>
            </x-admin.filter-toolbar>

            @adminroute('admin.catalog.products.bulk')<form id="bulk-products" class="ap-bulk" action="{{ route('admin.catalog.products.bulk') }}" method="POST" data-ap-bulk data-confirm="Change all selected products?" data-confirm-button="Change products">
                @csrf
                @method('PATCH')
                <p class="ap-count mb-0"><span data-ap-bulk-count>{{ number_format($products->total()) }} {{ $products->total() === 1 ? 'product' : 'products' }}</span></p>
                <div class="ap-bulk__go" data-ap-bulk-actions>
                    <label class="visually-hidden" for="bulk-action">With selected products</label>
                    <select id="bulk-action" name="action" class="form-select" required>
                        <option value="">With selected…</option>
                        <option value="activate">Set to Active</option>
                        <option value="deactivate">Set to Inactive</option>
                        <option value="feature">Mark as featured</option>
                        <option value="unfeature">Remove from featured</option>
                    </select>
                    <button type="submit" class="btn btn-light-secondary">Apply</button>
                </div>
            </form>@endadminroute
        </x-slot:toolbar>

        <x-slot:head>
            <th><input type="checkbox" class="form-check-input" data-ap-bulk-all aria-label="Select all products on this page"></th>
            <th>Product</th>
            <th>Category</th>
            <th>Price</th>
            <th>Stock</th>
            <th>Status</th>
            <th><span class="visually-hidden">Actions</span></th>
        </x-slot:head>

        @forelse ($products as $product)
            <tr>
                <td><input type="checkbox" class="form-check-input" name="products[]" value="{{ $product->id }}" form="bulk-products" data-ap-bulk-item aria-label="Select {{ $product->name }}"></td>
                <td>
                    @adminroute('admin.catalog.products.edit')<a class="ap-thumb" href="{{ route('admin.catalog.products.edit', $product) }}">@endadminroute
                        <img src="{{ storage_image_url($product->thumbnailImage()?->image, asset('images/placeholders/product.svg')) }}" width="48" height="48" alt="" loading="lazy">
                        <span><strong>{{ $product->name }}</strong>
                            <small>{{ $product->variants_count }} {{ $product->variants_count === 1 ? 'variant' : 'variants' }}{{ $product->is_featured ? ' · Featured' : '' }}</small>
                        </span>
                    @adminroute('admin.catalog.products.edit')</a>@endadminroute
                    @php
                        $marketplaceLabels = $product->visibleMarketplacePrices->pluck('marketplace')->unique()->map(fn ($key) => \App\Support\Marketplaces::label($key))->values();
                    @endphp
                    {!! $marketplaceLabels->isNotEmpty() ? '<br><span class="badge bg-light-success text-success mt-1" title="Marketplace prices shown to customers: '.e($marketplaceLabels->implode(', ')).'"><i class="ph ph-storefront me-1"></i>'.$marketplaceLabels->count().' Active</span>' : '' !!}
                </td>
                <td>{{ $product->category->name ?? '—' }}</td>
                <td class="text-nowrap">
                    @if ($product->variants_min_single_price === null)
                        —
                    @elseif ($product->variants_min_single_price == $product->variants_max_single_price)
                        ₹{{ $product->variants_min_single_price }}
                    @else
                        ₹{{ $product->variants_min_single_price }} - ₹{{ $product->variants_max_single_price }}
                    @endif
                </td>
                <td>
                    @if ($product->variants_count === 0)
                        <span class="text-muted">No variants</span>
                    @elseif ($product->variants_sum_stock_quantity > 0)
                        <x-admin.status-badge status="in_stock" label="In Stock" /><br><small class="text-muted">{{ number_format($product->variants_sum_stock_quantity) }} units</small>
                    @else
                        <x-admin.status-badge status="out_of_stock" label="Out of Stock" />
                    @endif
                </td>
                <td><x-admin.status-badge :status="$product->status" /></td>
                <td class="text-nowrap text-end">
                    @if ($product->status === 'active')
                        <a href="{{ route('products.show', $product->slug) }}" target="_blank" rel="noopener" class="btn btn-sm btn-info" title="View in store" aria-label="View {{ $product->name }} in the store"><i class="ph ph-arrow-square-out" aria-hidden="true"></i></a>
                    @endif
                    @adminroute('admin.catalog.products.edit')<a href="{{ route('admin.catalog.products.edit', $product) }}" class="btn btn-sm btn-warning" title="Edit Product" aria-label="Edit {{ $product->name }}"><i class="ph ph-pencil-simple" aria-hidden="true"></i></a>@endadminroute
                    @adminroute('admin.catalog.products.destroy')<form action="{{ route('admin.catalog.products.destroy', $product) }}" method="POST" class="d-inline" data-confirm="Delete {{ $product->name }}? It will disappear from the shop.">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger" title="Delete Product" aria-label="Delete {{ $product->name }}"><i class="ph ph-trash" aria-hidden="true"></i></button>
                    </form>@endadminroute
                </td>
            </tr>
        @empty
            <tr><td colspan="7"><x-admin.empty-state icon="ph ph-package">No products found. Try fewer filters, or add a product.</x-admin.empty-state></td></tr>
        @endforelse

        <x-slot:pagination>{{ $products->links() }}</x-slot:pagination>
    </x-admin.table-card>
</main>
</x-admin-layout>
