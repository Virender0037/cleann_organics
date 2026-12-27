<x-admin-layout title="Add CMS Page">

    <main id="ap-main" class="pc-container-edit">

        <x-admin.breadcrumb :items="[
            ['label' => 'CMS'],
            ['label' => 'Pages', 'url' => route('admin.cms.pages.index')],
            ['label' => 'Add Page'],
        ]" />
        <x-admin.page-header title="Add CMS Page" subtitle="Create a new website content page">
            <x-slot:actions>
                @adminroute('admin.cms.pages.index')<a href="{{ route('admin.cms.pages.index') }}" class="btn btn-light">
                    <i class="ph ph-arrow-left me-1"></i>
                    Back
                </a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>


        @include('admin.partials.alerts')

        @adminroute('admin.cms.pages.store')<form action="{{ route('admin.cms.pages.store') }}" method="POST" enctype="multipart/form-data">
            @csrf

            <div class="card mb-4">
                <div class="card-header">
                    <h5>Page Information</h5>
                </div>

                <div class="card-body">
                    <div class="row">

                        <div class="col-md-6 mb-3">
                            <label for="fld-title" class="form-label">Page Title <span class="text-danger">*</span></label>
                            <input id="fld-title" type="text" name="title" class="form-control @error('title') is-invalid @enderror" value="{{ old('title') }}" placeholder="About Us">
                            @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-slug" class="form-label">Slug</label>
                            <input id="fld-slug" type="text" name="slug" class="form-control @error('slug') is-invalid @enderror" value="{{ old('slug') }}" placeholder="about-us">
                            @error('slug') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-featured-image" class="form-label">Featured Image</label>
                            <input id="fld-featured-image" type="file" name="featured_image" class="form-control @error('featured_image') is-invalid @enderror" accept="image/*">
                            @error('featured_image') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-status" class="form-label">Status</label>
                            <select id="fld-status" name="status" class="form-select @error('status') is-invalid @enderror">
                                <option value="active" @selected(old('status', 'active') === 'active')>Active</option>
                                <option value="inactive" @selected(old('status') === 'inactive')>Inactive</option>
                            </select>
                            @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-12 mb-3">
                            <label for="fld-content" class="form-label">Page Content</label>
                            <textarea id="fld-content" name="content" class="form-control @error('content') is-invalid @enderror" rows="8" placeholder="Write page content here...">{{ old('content') }}</textarea>
                            @error('content') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header">
                    <h5>SEO Information</h5>
                </div>

                <div class="card-body">
                    <div class="row">

                        <div class="col-md-6 mb-3">
                            <label for="fld-meta-title" class="form-label">Meta Title</label>
                            <input id="fld-meta-title" type="text" name="meta_title" class="form-control @error('meta_title') is-invalid @enderror" value="{{ old('meta_title') }}" placeholder="Meta title">
                            @error('meta_title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-canonical-url" class="form-label">Canonical URL</label>
                            <input id="fld-canonical-url" type="text" name="canonical_url" class="form-control @error('canonical_url') is-invalid @enderror" value="{{ old('canonical_url') }}" placeholder="https://example.com/about-us">
                            @error('canonical_url') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-12 mb-3">
                            <label for="fld-meta-description" class="form-label">Meta Description</label>
                            <textarea id="fld-meta-description" name="meta_description" class="form-control @error('meta_description') is-invalid @enderror" rows="3" placeholder="Meta description">{{ old('meta_description') }}</textarea>
                            @error('meta_description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                    </div>
                </div>
            </div>

            <div class="text-end mb-4">
                @adminroute('admin.cms.pages.index')<a href="{{ route('admin.cms.pages.index') }}" class="btn btn-light">Cancel</a>@endadminroute

                <button type="submit" class="btn btn-primary">
                    <i class="ph ph-floppy-disk me-1"></i>
                    Create Page
                </button>
            </div>

        </form>@endadminroute

    </main>

</x-admin-layout>