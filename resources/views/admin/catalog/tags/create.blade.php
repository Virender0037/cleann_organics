<x-admin-layout title="Add Tag">

    <main id="ap-main" class="pc-container-edit">

        <x-admin.breadcrumb :items="[
            ['label' => 'Catalog'],
            ['label' => 'Tags', 'url' => route('admin.catalog.tags.index')],
            ['label' => 'Add Tag'],
        ]" />
        <x-admin.page-header title="Add Tag" subtitle="Create a new tag for products">
            <x-slot:actions>
                @adminroute('admin.catalog.tags.index')<a href="{{ route('admin.catalog.tags.index') }}" class="btn btn-light">
                    <i class="ph ph-arrow-left me-1"></i>
                    Back
                </a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>


        @include('admin.partials.alerts')

        <x-admin.form-card title="Tag Information" action="{{ route('admin.catalog.tags.store') }}">
            <div class="row">

                <div class="col-md-6 mb-3">
                    <label for="fld-name" class="form-label">Tag Name <span class="text-danger">*</span></label>
                    <input id="fld-name" type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name') }}" placeholder="Organic">
                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6 mb-3">
                    <label for="fld-slug" class="form-label">Slug</label>
                    <input id="fld-slug" type="text" name="slug" class="form-control @error('slug') is-invalid @enderror" value="{{ old('slug') }}" placeholder="organic">
                    @error('slug') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6 mb-3">
                    <label for="fld-status" class="form-label">Status</label>
                    <select id="fld-status" name="status" class="form-select @error('status') is-invalid @enderror">
                        <option value="active" @selected(old('status', 'active') === 'active')>Active</option>
                        <option value="inactive" @selected(old('status') === 'inactive')>Inactive</option>
                    </select>
                    @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

            </div>

            <x-slot:actions>
                @adminroute('admin.catalog.tags.index')<a href="{{ route('admin.catalog.tags.index') }}" class="btn btn-light">
                    Cancel
                </a>@endadminroute

                <button type="submit" class="btn btn-primary">
                    <i class="ph ph-floppy-disk me-1"></i>
                    Create Tag
                </button>
            </x-slot:actions>
        </x-admin.form-card>

    </main>

</x-admin-layout>
