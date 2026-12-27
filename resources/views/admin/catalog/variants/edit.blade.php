<x-admin-layout title="Edit Variant">
<main id="ap-main" class="pc-container-edit"> 
    <x-admin.breadcrumb :items="[
        ['label' => 'Catalog'],
        ['label' => 'Variants', 'url' => route('admin.catalog.variants.index')],
        ['label' => 'Edit Variant'],
    ]" />
    <x-admin.page-header title="Edit Variant" subtitle="Update product variant details">
        <x-slot:actions>
            @adminroute('admin.catalog.variants.index')<a href="{{ route('admin.catalog.variants.index') }}" class="btn btn-light">
                <i class="ph ph-arrow-left me-1"></i>
                Back
            </a>@endadminroute
        </x-slot:actions>
    </x-admin.page-header>


    @include('admin.partials.alerts')

    @adminroute('admin.catalog.variants.update')<form action="{{ route('admin.catalog.variants.update', $variant) }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <div class="card mb-4">
            <div class="card-header">
                <h5>Basic Variant Information</h5>
            </div>

            <div class="card-body">
                <div class="row">

                    <div class="col-md-6 mb-3">
                        <label for="fld-product-id" class="form-label">Product <span class="text-danger">*</span></label>
                        <select id="fld-product-id" name="product_id" class="form-select @error('product_id') is-invalid @enderror">
                            <option value="">Select Product</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" @selected((int) old('product_id', $variant->product_id) === $product->id)>
                                    {{ $product->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('product_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="fld-variant-name" class="form-label">Variant Name</label>
                        <input id="fld-variant-name" type="text" name="variant_name" class="form-control @error('variant_name') is-invalid @enderror" value="{{ old('variant_name', $variant->variant_name) }}">
                        @error('variant_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="fld-sku" class="form-label">SKU</label>
                        <input id="fld-sku" type="text" name="sku" class="form-control @error('sku') is-invalid @enderror" value="{{ old('sku', $variant->sku) }}">
                        @error('sku') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="fld-barcode" class="form-label">Barcode</label>
                        <input id="fld-barcode" type="text" name="barcode" class="form-control @error('barcode') is-invalid @enderror" value="{{ old('barcode', $variant->barcode) }}">
                        @error('barcode') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="fld-unit" class="form-label">Unit</label>
                        <select id="fld-unit" name="unit" class="form-select @error('unit') is-invalid @enderror">
                            <option value="">Select Unit</option>
                            <option value="kg" @selected(old('unit', $variant->unit) === 'kg')>Kg</option>
                            <option value="gram" @selected(old('unit', $variant->unit) === 'gram')>Gram</option>
                            <option value="litre" @selected(old('unit', $variant->unit) === 'litre')>Litre</option>
                            <option value="piece" @selected(old('unit', $variant->unit) === 'piece')>Piece</option>
                            <option value="pack" @selected(old('unit', $variant->unit) === 'pack')>Pack</option>
                        </select>
                        @error('unit') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="fld-size" class="form-label">Size</label>
                        <input id="fld-size" type="text" name="size" class="form-control @error('size') is-invalid @enderror" value="{{ old('size', $variant->size) }}">
                        @error('size') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="fld-weight" class="form-label">Weight (kg)</label>
                        <input id="fld-weight" type="number" step="0.01" name="weight" class="form-control @error('weight') is-invalid @enderror" value="{{ old('weight', $variant->weight) }}">
                        @error('weight') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="fld-length-cm" class="form-label">Length (cm)</label>
                        <input id="fld-length-cm" type="number" step="0.1" min="0.1" name="length_cm" class="form-control @error('length_cm') is-invalid @enderror" value="{{ old('length_cm', $variant->length_cm) }}" placeholder="Packed size">
                        @error('length_cm') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="fld-width-cm" class="form-label">Width (cm)</label>
                        <input id="fld-width-cm" type="number" step="0.1" min="0.1" name="width_cm" class="form-control @error('width_cm') is-invalid @enderror" value="{{ old('width_cm', $variant->width_cm) }}" placeholder="Packed size">
                        @error('width_cm') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="fld-height-cm" class="form-label">Height (cm)</label>
                        <input id="fld-height-cm" type="number" step="0.1" min="0.1" name="height_cm" class="form-control @error('height_cm') is-invalid @enderror" value="{{ old('height_cm', $variant->height_cm) }}" placeholder="Packed size">
                        @error('height_cm') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="fld-color" class="form-label">Color</label>
                        <input id="fld-color" type="text" name="color" class="form-control @error('color') is-invalid @enderror" value="{{ old('color', $variant->color) }}">
                        @error('color') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="fld-pack-quantity" class="form-label">Pack Quantity</label>
                        <input id="fld-pack-quantity" type="text" name="pack_quantity" class="form-control @error('pack_quantity') is-invalid @enderror" value="{{ old('pack_quantity', $variant->pack_quantity) }}">
                        @error('pack_quantity') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="fld-sort-order" class="form-label">Sort Order</label>
                        <input id="fld-sort-order" type="number" name="sort_order" class="form-control @error('sort_order') is-invalid @enderror" value="{{ old('sort_order', $variant->sort_order) }}">
                        @error('sort_order') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">
                <h5>Tier Pricing</h5>
            </div>

            <div class="card-body">

                <div class="mb-3">
                    <label for="fld-enable-tiered-pricing" class="form-label">Tiered Pricing</label>
                    <select id="fld-enable-tiered-pricing" name="enable_tiered_pricing" class="form-select @error('enable_tiered_pricing') is-invalid @enderror">
                        <option value="0" @selected((string) old('enable_tiered_pricing', (int) $variant->enable_tiered_pricing) === '0')>Disable Tiered Pricing</option>
                        <option value="1" @selected((string) old('enable_tiered_pricing', (int) $variant->enable_tiered_pricing) === '1')>Enable Tiered Pricing</option>
                    </select>
                    @error('enable_tiered_pricing') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="row">

                    <div class="col-md-2 mb-3">
                        <label for="fld-single-quantity" class="form-label">Single Qty</label>
                        <input id="fld-single-quantity" type="number" name="single_quantity" class="form-control @error('single_quantity') is-invalid @enderror" value="{{ old('single_quantity', $variant->single_quantity) }}">
                        @error('single_quantity') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-2 mb-3">
                        <label for="fld-single-price" class="form-label">Single Price</label>
                        <input id="fld-single-price" type="number" step="0.01" name="single_price" class="form-control @error('single_price') is-invalid @enderror" value="{{ old('single_price', $variant->single_price) }}">
                        @error('single_price') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-2 mb-3">
                        <label for="fld-standard-quantity" class="form-label">Standard Qty</label>
                        <input id="fld-standard-quantity" type="number" name="standard_quantity" class="form-control @error('standard_quantity') is-invalid @enderror" value="{{ old('standard_quantity', $variant->standard_quantity) }}">
                        @error('standard_quantity') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-2 mb-3">
                        <label for="fld-standard-price" class="form-label">Standard Price</label>
                        <input id="fld-standard-price" type="number" step="0.01" name="standard_price" class="form-control @error('standard_price') is-invalid @enderror" value="{{ old('standard_price', $variant->standard_price) }}">
                        @error('standard_price') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-2 mb-3">
                        <label for="fld-discount-quantity" class="form-label">Discount Qty</label>
                        <input id="fld-discount-quantity" type="number" name="discount_quantity" class="form-control @error('discount_quantity') is-invalid @enderror" value="{{ old('discount_quantity', $variant->discount_quantity) }}">
                        @error('discount_quantity') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-2 mb-3">
                        <label for="fld-discount-price" class="form-label">Discount Price</label>
                        <input id="fld-discount-price" type="number" step="0.01" name="discount_price" class="form-control @error('discount_price') is-invalid @enderror" value="{{ old('discount_price', $variant->discount_price) }}">
                        @error('discount_price') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                </div>
            </div>
        </div>

        @include('admin.catalog.variants.partials.comparison-price', ['variant' => $variant])

        <div class="card mb-4">
            <div class="card-header">
                <h5>Inventory</h5>
            </div>

            <div class="card-body">
                <div class="row">

                    <div class="col-md-4 mb-3">
                        <label for="fld-stock-quantity" class="form-label">Stock Quantity</label>
                        <input id="fld-stock-quantity" type="number" name="stock_quantity" class="form-control @error('stock_quantity') is-invalid @enderror" value="{{ old('stock_quantity', $variant->stock_quantity) }}" @readonly(! \App\Support\AdminAccess::allows('inventory.update'))>
                        <input type="hidden" name="stock_was" value="{{ $variant->stock_quantity }}">
                        @error('stock_quantity') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="fld-low-stock-quantity" class="form-label">Low Stock Quantity</label>
                        <input id="fld-low-stock-quantity" type="number" name="low_stock_quantity" class="form-control @error('low_stock_quantity') is-invalid @enderror" value="{{ old('low_stock_quantity', $variant->low_stock_quantity) }}">
                        @error('low_stock_quantity') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="fld-stock-status" class="form-label">Stock Status</label>
                        <select id="fld-stock-status" name="stock_status" class="form-select @error('stock_status') is-invalid @enderror">
                            <option value="in_stock" @selected(old('stock_status', $variant->stock_status) === 'in_stock')>In Stock</option>
                            <option value="out_of_stock" @selected(old('stock_status', $variant->stock_status) === 'out_of_stock')>Out of Stock</option>
                        </select>
                        @error('stock_status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="fld-is-default" class="form-label">Default Variant</label>
                        <select id="fld-is-default" name="is_default" class="form-select @error('is_default') is-invalid @enderror">
                            <option value="0" @selected((string) old('is_default', (int) $variant->is_default) === '0')>No</option>
                            <option value="1" @selected((string) old('is_default', (int) $variant->is_default) === '1')>Yes</option>
                        </select>
                        @error('is_default') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="fld-status" class="form-label">Status</label>
                        <select id="fld-status" name="status" class="form-select @error('status') is-invalid @enderror">
                            <option value="active" @selected(old('status', $variant->status) === 'active')>Active</option>
                            <option value="inactive" @selected(old('status', $variant->status) === 'inactive')>Inactive</option>
                        </select>
                        @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                </div>
            </div>
        </div>

        @include('admin.catalog.variants.partials.media-manager', ['variant' => $variant])

        <div class="text-end mb-4">
            @adminroute('admin.catalog.variants.index')<a href="{{ route('admin.catalog.variants.index') }}" class="btn btn-light">
                Cancel
            </a>@endadminroute

            <button type="submit" class="btn btn-primary">
                <i class="ph ph-floppy-disk me-1"></i>
                Update Variant
            </button>
        </div>

    </form>@endadminroute

    <script src="{{ admin_asset('assets/js/admin/variant-media-manager.js') }}"></script>
</main>
</x-admin-layout>