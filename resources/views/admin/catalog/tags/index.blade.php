<x-admin-layout title="Product Tags">

    <main id="ap-main" class="pc-container-edit">

        <x-admin.breadcrumb :items="[['label' => 'Catalog'], ['label' => 'Tags']]" />
        <x-admin.page-header title="Product Tags" subtitle="Manage tags used for products">
            <x-slot:actions>
                @adminroute('admin.catalog.tags.import')<a href="{{ route('admin.catalog.tags.import') }}" class="btn btn-light-primary me-2">
                    <i class="ph ph-upload-simple"></i>
                    Import
                </a>@endadminroute
                @adminroute('admin.catalog.tags.export')<a href="{{ route('admin.catalog.tags.export', request()->query()) }}" class="btn btn-light-secondary me-2">
                    <i class="ph ph-download-simple"></i>
                    Export
                </a>@endadminroute
                @adminroute('admin.catalog.tags.create')<a href="{{ route('admin.catalog.tags.create') }}" class="btn btn-primary">
                    <i class="ph ph-plus me-1"></i>
                    Add Tag
                </a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>


        @include('admin.partials.alerts')

        <x-admin.table-card title="Tag List">
            <x-slot:toolbar>
                <x-admin.filter-toolbar action="{{ route('admin.catalog.tags.index') }}">
                    <div class="col-md-4">
                        <input aria-label="Search tag" type="text"
                               name="search"
                               class="form-control"
                               value="{{ request('search') }}"
                               placeholder="Search tag"
                               onchange="this.form.submit()">
                    </div>

                    <div class="col-md-3">
                        <select name="status" class="form-select" onchange="this.form.submit()" aria-label="Filter by Status">
                            <option value="">All Status</option>
                            <option value="active" @selected(request('status') === 'active')>Active</option>
                            <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                        </select>
                    </div>
                </x-admin.filter-toolbar>
            </x-slot:toolbar>

            <x-slot:head>
                <th>#</th>
                <th>Tag Name</th>
                <th>Slug</th>
                <th>Products</th>
                <th>Status</th>
                <th width="130">Action</th>
            </x-slot:head>

            @forelse ($tags as $tag)
                <tr>
                    <td>{{ $tag->id }}</td>
                    <td><strong>{{ $tag->name }}</strong></td>
                    <td>{{ $tag->slug }}</td>
                    <td>{{ $tag->products_count }} Products</td>
                    <td>
                        <x-admin.status-badge :status="$tag->status" />
                    </td>
                    <td>
                        @adminroute('admin.catalog.tags.edit')<a href="{{ route('admin.catalog.tags.edit', $tag) }}"
                           class="btn btn-sm btn-warning"
                           title="Edit Tag" aria-label="Edit Tag">
                            <i class="ph ph-pencil-simple"></i>
                        </a>@endadminroute

                        @adminroute('admin.catalog.tags.destroy')<form action="{{ route('admin.catalog.tags.destroy', $tag) }}" method="POST" class="d-inline" data-confirm="Delete this tag?">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-danger" title="Delete Tag" aria-label="Delete Tag">
                                <i class="ph ph-trash"></i>
                            </button>
                        </form>@endadminroute
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">
                        <x-admin.empty-state>No tags found.</x-admin.empty-state>
                    </td>
                </tr>
            @endforelse

            <x-slot:pagination>
                {{ $tags->links() }}
            </x-slot:pagination>
        </x-admin.table-card>

    </main>

</x-admin-layout>
