<x-admin-layout title="Edit Product">
    <main id="ap-main" class="pc-container-edit">  
    <x-admin.breadcrumb :items="[
        ['label' => 'Catalog'],
        ['label' => 'Products', 'url' => route('admin.catalog.products.index')],
        ['label' => 'Edit Product'],
    ]" />
    <x-admin.page-header :title="$product->name" subtitle="Edit product">
        <x-slot:actions>
            @if ($product->status === 'active')
                <a href="{{ route('products.show', $product->slug) }}" target="_blank" rel="noopener" class="btn btn-light-secondary"><i class="ph ph-arrow-square-out me-1" aria-hidden="true"></i> View in store</a>
            @endif
            @adminroute('admin.catalog.products.relations.index')<a href="{{ route('admin.catalog.products.relations.index', $product) }}" class="btn btn-light-secondary"><i class="ph ph-link me-1" aria-hidden="true"></i> Related products</a> @endadminroute
            @adminroute('admin.catalog.products.preview')<a href="{{ route('admin.catalog.products.preview', $product) }}" target="_blank" rel="noopener" class="btn btn-light-secondary">Preview</a> @endadminroute
            @adminroute('admin.catalog.products.index')<a href="{{ route('admin.catalog.products.index') }}" class="btn btn-light">
                <i class="ph ph-arrow-left me-1"></i>
                Back
            </a>@endadminroute
        </x-slot:actions>
    </x-admin.page-header>


    @include('admin.partials.alerts')

    <nav class="ap-sections" aria-label="Sections of this product">
        <a href="#general">General</a><a href="#description">Description</a><a href="#display">Display &amp; returns</a><a href="#seo">SEO</a><a href="#specs">Specifications</a><a href="#variants">Variants, prices &amp; stock</a><a href="#rating">Rating</a><a href="#marketplaces">Marketplace prices</a>
    </nav>

    @adminroute('admin.catalog.products.update')<form action="{{ route('admin.catalog.products.update', $product) }}" method="POST">
        @csrf
        @method('PUT')

        <div class="card mb-4" id="general">
            <div class="card-header">
                <h5>Basic Information</h5>
            </div>

            <div class="card-body">
                <div class="row">

                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="p-name">Product Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="p-name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $product->name) }}">
                        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="p-slug">Slug</label>
                        <input type="text" name="slug" id="p-slug" class="form-control @error('slug') is-invalid @enderror" value="{{ old('slug', $product->slug) }}">
                        @error('slug') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="p-category_id">Category <span class="text-danger">*</span></label>
                        <select name="category_id" id="p-category_id" class="form-select @error('category_id') is-invalid @enderror">
                            <option value="">Select Category</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected((int) old('category_id', $product->category_id) === $category->id)>
                                    {{ $category->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('category_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="p-tax_rate_id">Tax Rate</label>
                        <select name="tax_rate_id" id="p-tax_rate_id" class="form-select @error('tax_rate_id') is-invalid @enderror">
                            <option value="">Select Tax Rate</option>
                            @foreach ($taxRates as $taxRate)
                                <option value="{{ $taxRate->id }}" @selected((int) old('tax_rate_id', $product->tax_rate_id) === $taxRate->id)>
                                    {{ $taxRate->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('tax_rate_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="p-brand">Brand</label>
                        <input type="text" name="brand" id="p-brand" class="form-control @error('brand') is-invalid @enderror" value="{{ old('brand', $product->brand) }}">
                        @error('brand') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="p-status">Status</label>
                        <select name="status" id="p-status" class="form-select @error('status') is-invalid @enderror">
                            <option value="draft" @selected(old('status', $product->status) === 'draft')>Draft</option>
                            <option value="active" @selected(old('status', $product->status) === 'active')>Active</option>
                            <option value="inactive" @selected(old('status', $product->status) === 'inactive')>Inactive</option>
                        </select>
                        @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                </div>
            </div>
        </div>

        <div class="card mb-4" id="description">
            <div class="card-header">
                <h5>Description</h5>
            </div>

            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label" for="p-short_description">Short Description</label>
                    <textarea name="short_description" id="p-short_description" class="form-control @error('short_description') is-invalid @enderror" rows="3">{{ old('short_description', $product->short_description) }}</textarea>
                    @error('short_description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="mb-3">
                    <label class="form-label" for="p-description">Full Description</label>
                    <textarea name="description" id="p-description" class="form-control @error('description') is-invalid @enderror" rows="6">{{ old('description', $product->description) }}</textarea>
                    @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
        </div>

        <div class="card mb-4" id="display">
            <div class="card-header">
                <h5>Return & Display Settings</h5>
            </div>

            <div class="card-body">
                <div class="row">

                    <div class="col-md-3 mb-3">
                        <label class="form-label" for="p-is_returnable">Returnable</label>
                        <select name="is_returnable" id="p-is_returnable" class="form-select @error('is_returnable') is-invalid @enderror">
                            <option value="0" @selected((string) old('is_returnable', (int) $product->is_returnable) === '0')>No</option>
                            <option value="1" @selected((string) old('is_returnable', (int) $product->is_returnable) === '1')>Yes</option>
                        </select>
                        @error('is_returnable') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-3 mb-3">
                        <label class="form-label" for="p-return_days">Return Days</label>
                        <input type="number" name="return_days" id="p-return_days" class="form-control @error('return_days') is-invalid @enderror" value="{{ old('return_days', $product->return_days) }}">
                        @error('return_days') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-3 mb-3">
                        <label class="form-label" for="p-sort_order">Sort Order</label>
                        <input type="number" name="sort_order" id="p-sort_order" class="form-control @error('sort_order') is-invalid @enderror" value="{{ old('sort_order', $product->sort_order) }}">
                        @error('sort_order') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-3 mb-3">
                        <label class="form-label" for="p-is_featured">Featured</label>
                        <select name="is_featured" id="p-is_featured" class="form-select @error('is_featured') is-invalid @enderror">
                            <option value="0" @selected((string) old('is_featured', (int) $product->is_featured) === '0')>No</option>
                            <option value="1" @selected((string) old('is_featured', (int) $product->is_featured) === '1')>Yes</option>
                        </select>
                        @error('is_featured') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-3 mb-3">
                        <label class="form-label" for="p-is_latest">Latest</label>
                        <select name="is_latest" id="p-is_latest" class="form-select @error('is_latest') is-invalid @enderror">
                            <option value="0" @selected((string) old('is_latest', (int) $product->is_latest) === '0')>No</option>
                            <option value="1" @selected((string) old('is_latest', (int) $product->is_latest) === '1')>Yes</option>
                        </select>
                        @error('is_latest') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-3 mb-3">
                        <label class="form-label" for="p-is_best_seller">Best Seller</label>
                        <select name="is_best_seller" id="p-is_best_seller" class="form-select @error('is_best_seller') is-invalid @enderror">
                            <option value="0" @selected((string) old('is_best_seller', (int) $product->is_best_seller) === '0')>No</option>
                            <option value="1" @selected((string) old('is_best_seller', (int) $product->is_best_seller) === '1')>Yes</option>
                        </select>
                        @error('is_best_seller') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-12 mb-3">
                        <label class="form-label">Tags</label>
                        <div>
                            @foreach ($tags as $tag)
                                <div class="form-check form-check-inline">
                                    <input type="checkbox" name="tags[]" value="{{ $tag->id }}" class="form-check-input" id="tag-{{ $tag->id }}" @checked(collect(old('tags', $product->tags->pluck('id')))->contains($tag->id))>
                                    <label class="form-check-label" for="tag-{{ $tag->id }}">{{ $tag->name }}</label>
                                </div>
                            @endforeach
                        </div>
                        @error('tags') <div class="text-danger small">{{ $message }}</div> @enderror
                    </div>

                </div>
            </div>
        </div>

        <div class="card mb-4" id="seo">
            <div class="card-header">
                <h5>SEO Information</h5>
            </div>

            <div class="card-body">
                <div class="row">

                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="p-meta_title">Meta Title</label>
                        <input type="text" name="meta_title" id="p-meta_title" class="form-control @error('meta_title') is-invalid @enderror" value="{{ old('meta_title', $product->meta_title) }}">
                        @error('meta_title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="p-canonical_url">Canonical URL</label>
                        <input type="text" name="canonical_url" id="p-canonical_url" class="form-control @error('canonical_url') is-invalid @enderror" value="{{ old('canonical_url', $product->canonical_url) }}">
                        @error('canonical_url') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-12 mb-3">
                        <label class="form-label" for="p-meta_keywords">Meta Keywords</label>
                        <textarea name="meta_keywords" id="p-meta_keywords" class="form-control @error('meta_keywords') is-invalid @enderror" rows="2">{{ old('meta_keywords', $product->meta_keywords) }}</textarea>
                        @error('meta_keywords') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-12 mb-3">
                        <label class="form-label" for="p-meta_description">Meta Description</label>
                        <textarea name="meta_description" id="p-meta_description" class="form-control @error('meta_description') is-invalid @enderror" rows="3">{{ old('meta_description', $product->meta_description) }}</textarea>
                        @error('meta_description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                </div>
            </div>
        </div>

        <div class="card mb-4" id="specs">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5>Specifications</h5>
                <button type="button" class="btn btn-sm btn-light-primary" id="add-specification">
                    <i class="ph ph-plus me-1"></i>
                    Add Specification
                </button>
            </div>

            <div class="card-body">
                <div id="specifications-container">
                    @forelse (old('specifications', $product->specifications->map(fn ($spec) => ['title' => $spec->title, 'value' => $spec->value])->all()) as $index => $spec)
                        <div class="row specification-row mb-2 align-items-start">
                            <div class="col-md-5">
                                <input type="text" name="specifications[{{ $index }}][title]" aria-label="Specification name" class="form-control @error('specifications.'.$index.'.title') is-invalid @enderror" placeholder="e.g. Weight" value="{{ $spec['title'] ?? '' }}">
                                @error('specifications.'.$index.'.title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <input type="text" name="specifications[{{ $index }}][value]" aria-label="Specification value" class="form-control" placeholder="e.g. 500g" value="{{ $spec['value'] ?? '' }}">
                            </div>
                            <div class="col-md-1">
                                <button type="button" class="btn btn-sm btn-danger remove-specification" aria-label="Remove specification">
                                    <i class="ph ph-trash"></i>
                                </button>
                            </div>
                        </div>
                    @empty
                        <div class="row specification-row mb-2 align-items-start">
                            <div class="col-md-5">
                                <input type="text" name="specifications[0][title]" aria-label="Specification name" class="form-control" placeholder="e.g. Weight">
                            </div>
                            <div class="col-md-6">
                                <input type="text" name="specifications[0][value]" aria-label="Specification value" class="form-control" placeholder="e.g. 500g">
                            </div>
                            <div class="col-md-1">
                                <button type="button" class="btn btn-sm btn-danger remove-specification" aria-label="Remove specification">
                                    <i class="ph ph-trash"></i>
                                </button>
                            </div>
                        </div>
                    @endforelse
                </div>
                <small class="text-muted">Add key/value details such as Weight, Origin, Material, Shelf Life.</small>
            </div>
        </div>

        <div class="ap-savebar">
            @adminroute('admin.catalog.products.index')<a href="{{ route('admin.catalog.products.index') }}" class="btn btn-light">
                Cancel
            </a>@endadminroute

            <button type="submit" class="btn btn-primary">
                <i class="ph ph-floppy-disk me-1"></i>
                Update Product
            </button>
        </div>

    </form>@endadminroute

    @include('admin.catalog.products._variants')
    <div id="rating">@include('admin.catalog.products._rating-summary')</div>

    <div id="marketplaces">@include('admin.catalog.products._marketplace-pricing')</div>

    <template id="specification-row-template">
        <div class="row specification-row mb-2 align-items-start">
            <div class="col-md-5">
                <input type="text" name="specifications[__INDEX__][title]" aria-label="Specification name" class="form-control" placeholder="e.g. Weight">
            </div>
            <div class="col-md-6">
                <input type="text" name="specifications[__INDEX__][value]" aria-label="Specification value" class="form-control" placeholder="e.g. 500g">
            </div>
            <div class="col-md-1">
                <button type="button" class="btn btn-sm btn-danger remove-specification" aria-label="Remove specification">
                    <i class="ph ph-trash"></i>
                </button>
            </div>
        </div>
    </template>

    <script>
        (function () {
            var container = document.getElementById('specifications-container');
            var template = document.getElementById('specification-row-template');
            var addButton = document.getElementById('add-specification');
            var nextIndex = container.querySelectorAll('.specification-row').length;

            addButton.addEventListener('click', function () {
                var html = template.innerHTML.replace(/__INDEX__/g, nextIndex);
                var wrapper = document.createElement('div');
                wrapper.innerHTML = html.trim();
                container.appendChild(wrapper.firstElementChild);
                nextIndex++;
            });

            container.addEventListener('click', function (event) {
                var button = event.target.closest('.remove-specification');
                if (button) {
                    button.closest('.specification-row').remove();
                }
            });
        })();
    </script>
</main>
</x-admin-layout>