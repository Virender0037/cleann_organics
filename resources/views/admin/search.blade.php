<x-admin-layout title="Search">
    <main id="ap-main" class="pc-container-edit">
        <x-admin.breadcrumb :items="[['label' => 'Search']]" />
        <x-admin.page-header title="Search" :subtitle="$q === '' ? 'Find an order, customer, product or admin page' : 'Results for “'.$q.'”'" />

        @php($total = collect($results)->sum(fn ($rows) => $rows->count()))

        @if (mb_strlen($q) < 2)
            <div class="card"><x-admin.empty-state icon="ph ph-magnifying-glass">Type at least two characters in the search box above: an order number, AWB number, name, email, phone, product or SKU.</x-admin.empty-state></div>
        @elseif ($total === 0)
            <div class="card"><x-admin.empty-state icon="ph ph-magnifying-glass">Nothing matches “{{ $q }}”. Check the spelling or try part of the word.</x-admin.empty-state></div>
        @else
            <div class="ap-results">
                @if ($results['orders']->isNotEmpty())
                    <section class="card"><h2>Orders</h2>
                        @foreach ($results['orders'] as $order)
                            @adminroute('admin.sales.orders.show')<a href="{{ route('admin.sales.orders.show', $order) }}">@endadminroute<span><strong>#{{ $order->order_number }}</strong><small>{{ $order->user->name ?? '—' }} · {{ $order->created_at->inStoreTime()->format('d M Y') }}</small></span><x-admin.status-badge :status="$order->order_status" />@adminroute('admin.sales.orders.show')</a>@endadminroute
                        @endforeach
                        @adminroute('admin.sales.orders.index')<a class="ap-results__more" href="{{ route('admin.sales.orders.index', ['search' => $q]) }}">All matching orders</a>@endadminroute
                    </section>
                @endif
                @if ($results['customers']->isNotEmpty())
                    <section class="card"><h2>Customers</h2>
                        @foreach ($results['customers'] as $customer)
                            @adminroute('admin.customers.show')<a href="{{ route('admin.customers.show', $customer) }}">@endadminroute<span><strong>{{ $customer->name }}</strong><small>{{ $customer->email }}</small></span>@adminroute('admin.customers.show')</a>@endadminroute
                        @endforeach
                        @adminroute('admin.customers.index')<a class="ap-results__more" href="{{ route('admin.customers.index', ['search' => $q]) }}">All matching customers</a>@endadminroute
                    </section>
                @endif
                @if ($results['products']->isNotEmpty())
                    <section class="card"><h2>Products</h2>
                        @foreach ($results['products'] as $product)
                            @adminroute('admin.catalog.products.edit')<a href="{{ route('admin.catalog.products.edit', $product) }}">@endadminroute<span><strong>{{ $product->name }}</strong><small>{{ $product->category->name ?? 'No category' }}</small></span><x-admin.status-badge :status="$product->status" />@adminroute('admin.catalog.products.edit')</a>@endadminroute
                        @endforeach
                        @adminroute('admin.catalog.products.index')<a class="ap-results__more" href="{{ route('admin.catalog.products.index', ['search' => $q]) }}">All matching products</a>@endadminroute
                    </section>
                @endif
                @if ($results['pages']->isNotEmpty())
                    <section class="card"><h2>Admin pages</h2>
                        @foreach ($results['pages'] as $page)
                            <a href="{{ $page['url'] }}"><span><strong>{{ $page['label'] }}</strong><small>{{ $page['group'] }}</small></span></a>
                        @endforeach
                    </section>
                @endif
            </div>
        @endif
    </main>
</x-admin-layout>
