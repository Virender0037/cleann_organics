<x-admin-layout title="FAQs">
    <main id="ap-main" class="pc-container-edit">

        <x-admin.breadcrumb :items="[['label' => 'CMS'], ['label' => 'FAQs']]" />
        <x-admin.page-header title="FAQs" subtitle="Manage frequently asked questions">
            <x-slot:actions>
                @adminroute('admin.cms.faqs.create')<a href="{{ route('admin.cms.faqs.create') }}" class="btn btn-primary">
                    <i class="ph ph-plus me-1"></i>
                    Add FAQ
                </a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>


        @include('admin.partials.alerts')

        <x-admin.table-card title="FAQ List">
            <x-slot:toolbar>
                <x-admin.filter-toolbar action="{{ route('admin.cms.faqs.index') }}">
                    <div class="col-md-4">
                        <input aria-label="Search question" type="text"
                               name="search"
                               class="form-control"
                               value="{{ request('search') }}"
                               placeholder="Search question"
                               onchange="this.form.submit()">
                    </div>

                    <div class="col-md-3">
                        <select name="status" class="form-select" onchange="this.form.submit()" aria-label="Filter by Status">
                            <option value="">All Status</option>
                            <option value="active" @selected(request('status') === 'active')>Active</option>
                            <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <select name="topic" class="form-select" onchange="this.form.submit()" aria-label="Filter by Topics">
                            <option value="">All Topics</option>
                            @foreach (\App\Models\Faq::TOPICS as $topic)
                                <option value="{{ $topic }}" @selected(request('topic') === $topic)>{{ $topic }}</option>
                            @endforeach
                        </select>
                    </div>
                </x-admin.filter-toolbar>
            </x-slot:toolbar>

            <x-slot:head>
                <th>#</th>
                <th>Question</th>
                <th>Topic</th>
                <th>Sort Order</th>
                <th>Status</th>
                <th width="130">Action</th>
            </x-slot:head>

            @forelse ($faqs as $faq)
                <tr>
                    <td>{{ $faq->id }}</td>
                    <td><strong>{{ $faq->question }}</strong></td>
                    <td>{{ $faq->topic ?? '—' }}</td>
                    <td>{{ $faq->sort_order }}</td>
                    <td>
                        <x-admin.status-badge :status="$faq->status" />
                    </td>
                    <td>
                        @adminroute('admin.cms.faqs.edit')<a href="{{ route('admin.cms.faqs.edit', $faq) }}" class="btn btn-sm btn-warning" title="Edit FAQ" aria-label="Edit FAQ">
                            <i class="ph ph-pencil-simple"></i>
                        </a>@endadminroute

                        @adminroute('admin.cms.faqs.destroy')<form action="{{ route('admin.cms.faqs.destroy', $faq) }}" method="POST" class="d-inline" data-confirm="Delete this FAQ?">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-danger" title="Delete FAQ" aria-label="Delete FAQ">
                                <i class="ph ph-trash"></i>
                            </button>
                        </form>@endadminroute
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">
                        <x-admin.empty-state>No FAQs found.</x-admin.empty-state>
                    </td>
                </tr>
            @endforelse

            <x-slot:pagination>
                {{ $faqs->links() }}
            </x-slot:pagination>
        </x-admin.table-card>

    </main>
</x-admin-layout>
