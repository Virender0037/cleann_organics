<x-admin-layout title="Out of Stock Products">
  <main id="ap-main" class="pc-container-edit">

    <x-admin.breadcrumb :items="[['label' => 'Inventory'], ['label' => 'Out of Stock']]" />
    <x-admin.page-header title="Out of Stock Products" subtitle="Products and variants with zero stock or marked as out of stock">
        <x-slot:actions>
            @adminroute('admin.inventory.out-of-stock.export')<a href="{{ route('admin.inventory.out-of-stock.export', request()->query()) }}" class="btn btn-light-secondary">
                <i class="ph ph-download-simple me-1"></i>
                Export
            </a>@endadminroute
        </x-slot:actions>
    </x-admin.page-header>


    @include('admin.partials.alerts')

    <x-admin.table-card title="Out of Stock List">
        <x-slot:toolbar>
            <x-admin.filter-toolbar action="{{ route('admin.inventory.out-of-stock.index') }}">
                <div class="col-md-4">
                    <input aria-label="Search product, variant or SKU" type="text"
                           name="search"
                           class="form-control"
                           value="{{ request('search') }}"
                           placeholder="Search product, variant or SKU"
                           onchange="this.form.submit()">
                </div>

                <div class="col-md-3">
                    <select name="product_id" class="form-select" onchange="this.form.submit()" aria-label="Filter by Products">
                        <option value="">All Products</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected((int) request('product_id') === $product->id)>
                                {{ $product->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </x-admin.filter-toolbar>
        </x-slot:toolbar>

        <x-slot:head>
            <th>#</th>
            <th>Image</th>
            <th>Product</th>
            <th>Variant</th>
            <th>SKU</th>
            <th>Current Stock</th>
            <th>Stock Status</th>
            <th>Last Updated</th>
            <th width="120">Action</th>
        </x-slot:head>

        @forelse ($variants as $variant)
            <tr class="table-danger">
                <td>{{ $variant->id }}</td>

                <td>
                    <img src="{{ $variant->primaryImage ? storage_image_url($variant->primaryImage->image, asset('images/placeholders/product.svg')) : asset('images/placeholders/product.svg') }}"
                         width="50"
                         height="50"
                         class="rounded"
                         alt="Product">
                </td>

                <td>
                    <strong>{{ $variant->product->name ?? '—' }}</strong>
                </td>

                <td>{{ $variant->variant_name ?? '—' }}</td>

                <td>{{ $variant->sku ?? '—' }}</td>

                <td>
                    <span class="fw-bold text-danger">{{ $variant->stock_quantity }}</span>
                </td>

                <td>
                    <x-admin.status-badge status="out_of_stock" />
                </td>

                <td>{{ $variant->updated_at->inStoreTime()->format('d M Y') }}</td>

                <td>
                    @adminroute('admin.catalog.variants.edit')<a href="{{ route('admin.catalog.variants.edit', $variant) }}"
                       class="btn btn-sm btn-warning"
                       title="Edit Variant" aria-label="Edit Variant">
                        <i class="ph ph-pencil-simple"></i>
                    </a>@endadminroute
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="9">
                    <x-admin.empty-state>No out-of-stock variants found.</x-admin.empty-state>
                </td>
            </tr>
        @endforelse

        <x-slot:pagination>
            {{ $variants->links() }}
        </x-slot:pagination>
    </x-admin.table-card>

 </main>
</x-admin-layout>
