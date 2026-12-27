<x-admin-layout title="Edit Testimonial">
    <main id="ap-main" class="pc-container-edit">

        <x-admin.breadcrumb :items="[
            ['label' => 'CMS'],
            ['label' => 'Testimonials', 'url' => route('admin.cms.testimonials.index')],
            ['label' => 'Edit Testimonial'],
        ]" />
        <x-admin.page-header title="Edit Testimonial" subtitle="Update customer testimonial">
            <x-slot:actions>
                @adminroute('admin.cms.testimonials.index')<a href="{{ route('admin.cms.testimonials.index') }}" class="btn btn-light">
                    <i class="ph ph-arrow-left me-1"></i>
                    Back
                </a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>


        @include('admin.partials.alerts')

        <x-admin.form-card title="Testimonial Information" action="{{ route('admin.cms.testimonials.update', $testimonial) }}" method="PUT" enctype="multipart/form-data">
            <div class="row">

                <div class="col-md-6 mb-3">
                    <label for="fld-name" class="form-label">Customer Name <span class="text-danger">*</span></label>
                    <input id="fld-name" type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $testimonial->name) }}">
                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6 mb-3">
                    <label for="fld-rating" class="form-label">Rating <span class="text-danger">*</span></label>
                    <select id="fld-rating" name="rating" class="form-select @error('rating') is-invalid @enderror">
                        <option value="5" @selected(old('rating', $testimonial->rating) == 5)>5 Stars</option>
                        <option value="4" @selected(old('rating', $testimonial->rating) == 4)>4 Stars</option>
                        <option value="3" @selected(old('rating', $testimonial->rating) == 3)>3 Stars</option>
                        <option value="2" @selected(old('rating', $testimonial->rating) == 2)>2 Stars</option>
                        <option value="1" @selected(old('rating', $testimonial->rating) == 1)>1 Star</option>
                    </select>
                    @error('rating') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6 mb-3">
                    <label for="fld-designation" class="form-label">Designation</label>
                    <input id="fld-designation" type="text" name="designation" class="form-control @error('designation') is-invalid @enderror" value="{{ old('designation', $testimonial->designation) }}">
                    @error('designation') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6 mb-3">
                    <label for="fld-city" class="form-label">City</label>
                    <input id="fld-city" type="text" name="city" class="form-control @error('city') is-invalid @enderror" value="{{ old('city', $testimonial->city) }}">
                    @error('city') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6 mb-3">
                    <label for="fld-company" class="form-label">Company</label>
                    <input id="fld-company" type="text" name="company" class="form-control @error('company') is-invalid @enderror" value="{{ old('company', $testimonial->company) }}">
                    @error('company') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6 mb-3">
                    <label for="fld-image" class="form-label">Customer Photo</label>
                    <input id="fld-image" type="file" name="image" class="form-control @error('image') is-invalid @enderror" accept="image/*">
                    @error('image') <div class="invalid-feedback">{{ $message }}</div> @enderror

                    @if ($testimonial->image)
                        <div class="mt-2">
                            <img src="{{ storage_image_url($testimonial->image, asset('images/placeholders/product.svg')) }}"
                                 class="rounded-circle border"
                                 width="90"
                                 height="90"
                                 alt="Customer">
                        </div>
                    @endif
                </div>

                <div class="col-md-6 mb-3">
                    <label for="fld-sort-order" class="form-label">Sort Order</label>
                    <input id="fld-sort-order" type="number" name="sort_order" class="form-control @error('sort_order') is-invalid @enderror" value="{{ old('sort_order', $testimonial->sort_order) }}">
                    @error('sort_order') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6 mb-3">
                    <label for="fld-status" class="form-label">Status</label>
                    <select id="fld-status" name="status" class="form-select @error('status') is-invalid @enderror">
                        <option value="active" @selected(old('status', $testimonial->status) === 'active')>Active</option>
                        <option value="inactive" @selected(old('status', $testimonial->status) === 'inactive')>Inactive</option>
                    </select>
                    @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6 mb-3 d-flex align-items-end">
                    <div class="form-check">
                        <input type="checkbox" name="is_featured" value="1" class="form-check-input" id="is_featured" @checked(old('is_featured', $testimonial->is_featured))>
                        <label class="form-check-label" for="is_featured">Featured Testimonial</label>
                    </div>
                </div>

                <div class="col-md-12 mb-3">
                    <label for="fld-message" class="form-label">Message <span class="text-danger">*</span></label>
                    <textarea id="fld-message" name="message" class="form-control @error('message') is-invalid @enderror" rows="5">{{ old('message', $testimonial->message) }}</textarea>
                    @error('message') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

            </div>

            <x-slot:actions>
                @adminroute('admin.cms.testimonials.index')<a href="{{ route('admin.cms.testimonials.index') }}" class="btn btn-light">Cancel</a>@endadminroute

                <button type="submit" class="btn btn-primary">
                    <i class="ph ph-floppy-disk me-1"></i>
                    Update Testimonial
                </button>
            </x-slot:actions>
        </x-admin.form-card>

    </main>
</x-admin-layout>
