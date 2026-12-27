@php
    /** Why shoppers do not see a chosen product, if they do not. */
    $hidden = fn (?\App\Models\Product $item) => match (true) {
        ! $item || $item->trashed() => 'Deleted, not shown',
        $item->status !== 'active' => 'Product is not active, not shown',
        $item->category?->status !== 'active' => 'Its category is not active, not shown',
        default => null,
    };
    $presenter = app(\App\Services\Storefront\PricePresenter::class);
@endphp
<x-admin-layout title="Related products">
    <main id="ap-main" class="pc-container-edit">
        <x-admin.breadcrumb :items="[['label' => 'Catalog'], ['label' => 'Products', 'url' => route('admin.catalog.products.index')], ['label' => $product->name, 'url' => route('admin.catalog.products.edit', $product)], ['label' => 'Related products']]" />
        <x-admin.page-header title="Related and complementary products" subtitle="Shown on the page of {{ $product->name }}">
            <x-slot:actions>
                @adminroute('admin.catalog.products.preview')<a class="btn btn-light-secondary" target="_blank" rel="noopener" href="{{ route('admin.catalog.products.preview', $product) }}">Preview product page</a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>
        @include('admin.partials.alerts')

        @adminroute('admin.catalog.products.relations.store')
        <section class="card mb-4">
            <div class="card-header"><h2 class="h5">Add a product</h2></div>
            <div class="card-body">
                <form method="GET" action="{{ route('admin.catalog.products.relations.index', $product) }}" class="ap-filters">
                    <div class="ap-filters__search"><label for="q">Product name or SKU</label><input type="search" id="q" name="q" class="form-control" maxlength="100" value="{{ $search }}"></div>
                    <div class="ap-filters__go"><button class="btn btn-primary">Search</button></div>
                </form>
                @if ($found?->isEmpty())
                    <p class="mb-0 mt-3">No product found for “{{ $search }}”.</p>
                @elseif ($found)
                    <ul class="ap-relations mt-3">
                        @foreach ($found as $item)
                            <li>
                                <img src="{{ storage_image_url($item->thumbnailImage()?->image, asset('images/placeholders/product.svg')) }}" alt="" width="56" height="56" loading="lazy">
                                <div><strong>{{ $item->name }}</strong><small>{{ $hidden($item) ?? $item->category?->name }}</small></div>
                                @foreach (\App\Models\ProductRelation::TYPES as $type => $label)
                                    @if ($groups->get($type)?->contains('related_product_id', $item->id))
                                        <span class="text-muted">In {{ $label }}</span>
                                    @else
                                        <form method="POST" action="{{ route('admin.catalog.products.relations.store', $product) }}">@csrf
                                            <input type="hidden" name="type" value="{{ $type }}"><input type="hidden" name="related_product_id" value="{{ $item->id }}">
                                            <button class="btn btn-sm btn-light-secondary" aria-label="Add {{ $item->name }} to {{ $label }}">Add to {{ $label }}</button>
                                        </form>
                                    @endif
                                @endforeach
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>
        @endadminroute

        @foreach (\App\Models\ProductRelation::TYPES as $type => $label)
            <section class="card mb-4">
                <div class="card-header"><h2 class="h5">{{ $label }}</h2></div>
                <div class="card-body">
                    @if ($groups->get($type, collect())->isEmpty())
                        <p class="text-muted mb-0">No products chosen, so this section is not shown.</p>
                    @else
                        <ol class="ap-relations">
                            @foreach ($groups[$type] as $relation)
                                @php($item = $relation->related)
                                @php($price = $item ? $presenter->forProduct($item) : null)
                                @php($problem = $hidden($item))
                                <li @class(['is-off' => $problem || ! $relation->is_active])>
                                    <img src="{{ storage_image_url($item?->thumbnailImage()?->image, asset('images/placeholders/product.svg')) }}" alt="" width="56" height="56" loading="lazy">
                                    <div>
                                        <strong>{{ $item->name ?? 'Deleted product' }}</strong>
                                        <small>{{ $price ? '₹'.number_format($price['price'], 2) : 'No price' }} · {{ $item?->variants->contains(fn ($variant) => $variant->isPurchasable()) ? 'In stock' : 'Out of stock' }}</small>
                                        @if ($problem || ! $relation->is_active)<small class="text-danger">{{ $problem ?? 'Hidden by staff' }}</small>@endif
                                    </div>
                                    @adminroute('admin.catalog.products.relations.update')
                                    <form method="POST" action="{{ route('admin.catalog.products.relations.update', [$product, $relation]) }}" class="ap-relations__actions">@csrf @method('PATCH')
                                        <button name="do" value="up" class="btn btn-sm btn-light-secondary" @disabled($loop->first) aria-label="Move {{ $item->name ?? 'product' }} up"><i class="ph ph-arrow-up" aria-hidden="true"></i></button>
                                        <button name="do" value="down" class="btn btn-sm btn-light-secondary" @disabled($loop->last) aria-label="Move {{ $item->name ?? 'product' }} down"><i class="ph ph-arrow-down" aria-hidden="true"></i></button>
                                        <button name="do" value="{{ $relation->is_active ? 'hide' : 'show' }}" class="btn btn-sm btn-light-secondary">{{ $relation->is_active ? 'Hide' : 'Show' }}<span class="visually-hidden"> {{ $item->name ?? 'product' }}</span></button>
                                    </form>
                                    @endadminroute
                                    @adminroute('admin.catalog.products.relations.destroy')
                                    <form method="POST" action="{{ route('admin.catalog.products.relations.destroy', [$product, $relation]) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Remove<span class="visually-hidden"> {{ $item->name ?? 'product' }}</span></button></form>
                                    @endadminroute
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            </section>
        @endforeach
        <p class="ap-note">These lists are your choice. They say nothing about what customers bought together. The “Related Products” section below them is made automatically from the same category and tags, and leaves out products already shown here.</p>
    </main>
</x-admin-layout>
