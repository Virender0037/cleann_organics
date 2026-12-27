<x-admin-layout title="Edit Customer">

    <main id="ap-main" class="pc-container-edit">

        <x-admin.breadcrumb :items="[
            ['label' => 'Customers', 'url' => route('admin.customers.index')],
            ['label' => 'Edit Customer'],
        ]" />
        <x-admin.page-header title="Edit Customer" subtitle="Update customer account information">
            <x-slot:actions>
                @adminroute('admin.customers.index')<a href="{{ route('admin.customers.index') }}" class="btn btn-light">
                    <i class="ph ph-arrow-left me-1"></i>
                    Back
                </a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>


        @adminroute('admin.customers.update')<form action="{{ route('admin.customers.update', $customer) }}" method="POST" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            <div class="card">
                <div class="card-header">
                    <h5>Customer Information</h5>
                </div>

                <div class="card-body">

                    <div class="row">

                        <div class="col-md-6 mb-3">
                            <label for="fld-name" class="form-label">Customer Name</label>
                            <input id="fld-name" type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $customer->name) }}">
                            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-email" class="form-label">Email</label>
                            <input id="fld-email" type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $customer->email) }}">
                            @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-phone" class="form-label">Phone</label>
                            <input id="fld-phone" type="text" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone', $customer->phone) }}">
                            @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-status" class="form-label">Status</label>
                            <select id="fld-status" name="status" class="form-select @error('status') is-invalid @enderror">
                                <option value="active" @selected(old('status', $customer->status) === 'active')>Active</option>
                                <option value="inactive" @selected(old('status', $customer->status) === 'inactive')>Inactive</option>
                            </select>
                            @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-avatar" class="form-label">Profile Image</label>
                            <input id="fld-avatar" type="file" name="avatar" class="form-control @error('avatar') is-invalid @enderror">
                            @error('avatar') <div class="invalid-feedback">{{ $message }}</div> @enderror

                            <div class="mt-2">
                                <img src="{{ $customer->avatar ? storage_image_url($customer->avatar, asset('images/placeholders/product.svg')) : asset('images/placeholders/product.svg') }}"
                                     class="rounded border"
                                     width="90"
                                     height="90"
                                     alt="Customer">
                            </div>
                        </div>

                    </div>

                    <div class="text-end mt-4">
                        @adminroute('admin.customers.index')<a href="{{ route('admin.customers.index') }}" class="btn btn-light">
                            Cancel
                        </a>@endadminroute

                        <button type="submit" class="btn btn-primary">
                            <i class="ph ph-floppy-disk me-1"></i>
                            Update Customer
                        </button>
                    </div>

                </div>
            </div>

        </form>@endadminroute

    </main>

</x-admin-layout>