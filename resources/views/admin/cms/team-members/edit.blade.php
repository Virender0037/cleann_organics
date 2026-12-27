<x-admin-layout title="Edit Team Member">
    <main id="ap-main" class="pc-container-edit">

        <x-admin.breadcrumb :items="[
            ['label' => 'CMS'],
            ['label' => 'Team Members', 'url' => route('admin.cms.team-members.index')],
            ['label' => 'Edit Team Member'],
        ]" />
        <x-admin.page-header title="Edit Team Member" subtitle="Update team member profile information">
            <x-slot:actions>
                @adminroute('admin.cms.team-members.index')<a href="{{ route('admin.cms.team-members.index') }}" class="btn btn-light">
                    <i class="ph ph-arrow-left me-1"></i>
                    Back
                </a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>


        @include('admin.partials.alerts')

        @adminroute('admin.cms.team-members.update')<form action="{{ route('admin.cms.team-members.update', $teamMember) }}" method="POST" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            <div class="card mb-4">
                <div class="card-header">
                    <h5>Profile Information</h5>
                </div>

                <div class="card-body">
                    <div class="row">

                        <div class="col-md-6 mb-3">
                            <label for="fld-name" class="form-label">Full Name <span class="text-danger">*</span></label>
                            <input id="fld-name" type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $teamMember->name) }}">
                            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-designation" class="form-label">Designation <span class="text-danger">*</span></label>
                            <input id="fld-designation" type="text" name="designation" class="form-control @error('designation') is-invalid @enderror" value="{{ old('designation', $teamMember->designation) }}">
                            @error('designation') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-email" class="form-label">Email</label>
                            <input id="fld-email" type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $teamMember->email) }}">
                            @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-phone" class="form-label">Phone</label>
                            <input id="fld-phone" type="text" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone', $teamMember->phone) }}">
                            @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-image" class="form-label">Photo</label>
                            <input id="fld-image" type="file" name="image" class="form-control @error('image') is-invalid @enderror" accept="image/*">
                            @error('image') <div class="invalid-feedback">{{ $message }}</div> @enderror

                            @if ($teamMember->image)
                                <div class="mt-2">
                                    <img src="{{ storage_image_url($teamMember->image, asset('images/placeholders/product.svg')) }}"
                                         class="rounded-circle border"
                                         width="90"
                                         height="90"
                                         alt="Team Member">
                                </div>
                            @endif
                        </div>

                        <div class="col-md-3 mb-3">
                            <label for="fld-sort-order" class="form-label">Sort Order</label>
                            <input id="fld-sort-order" type="number" name="sort_order" class="form-control @error('sort_order') is-invalid @enderror" value="{{ old('sort_order', $teamMember->sort_order) }}">
                            @error('sort_order') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-3 mb-3">
                            <label for="fld-status" class="form-label">Status</label>
                            <select id="fld-status" name="status" class="form-select @error('status') is-invalid @enderror">
                                <option value="active" @selected(old('status', $teamMember->status) === 'active')>Active</option>
                                <option value="inactive" @selected(old('status', $teamMember->status) === 'inactive')>Inactive</option>
                            </select>
                            @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-12 mb-3">
                            <label for="fld-short-bio" class="form-label">Short Bio</label>
                            <textarea id="fld-short-bio" name="short_bio" class="form-control @error('short_bio') is-invalid @enderror" rows="4">{{ old('short_bio', $teamMember->short_bio) }}</textarea>
                            @error('short_bio') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header">
                    <h5>Social Links</h5>
                </div>

                <div class="card-body">
                    <div class="row">

                        <div class="col-md-6 mb-3">
                            <label for="fld-linkedin-url" class="form-label">LinkedIn URL</label>
                            <input id="fld-linkedin-url" type="url" name="linkedin_url" class="form-control @error('linkedin_url') is-invalid @enderror" value="{{ old('linkedin_url', $teamMember->linkedin_url) }}">
                            @error('linkedin_url') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-instagram-url" class="form-label">Instagram URL</label>
                            <input id="fld-instagram-url" type="url" name="instagram_url" class="form-control @error('instagram_url') is-invalid @enderror" value="{{ old('instagram_url', $teamMember->instagram_url) }}">
                            @error('instagram_url') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-facebook-url" class="form-label">Facebook URL</label>
                            <input id="fld-facebook-url" type="url" name="facebook_url" class="form-control @error('facebook_url') is-invalid @enderror" value="{{ old('facebook_url', $teamMember->facebook_url) }}">
                            @error('facebook_url') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-twitter-url" class="form-label">Twitter / X URL</label>
                            <input id="fld-twitter-url" type="url" name="twitter_url" class="form-control @error('twitter_url') is-invalid @enderror" value="{{ old('twitter_url', $teamMember->twitter_url) }}">
                            @error('twitter_url') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                    </div>
                </div>
            </div>

            <div class="text-end mb-4">
                @adminroute('admin.cms.team-members.index')<a href="{{ route('admin.cms.team-members.index') }}" class="btn btn-light">Cancel</a>@endadminroute

                <button type="submit" class="btn btn-primary">
                    <i class="ph ph-floppy-disk me-1"></i>
                    Update Team Member
                </button>
            </div>

        </form>@endadminroute

    </main>
</x-admin-layout>