<x-admin-layout title="Add Address">
    <main id="ap-main" class="pc-container-edit">

        <x-admin.breadcrumb :items="[
            ['label' => 'Customers', 'url' => route('admin.customers.index')],
            ['label' => 'Addresses', 'url' => route('admin.customers.addresses.index', $customer)],
            ['label' => 'Add Address'],
        ]" />
        <x-admin.page-header title="Add Address" subtitle="Add a new customer address">
            <x-slot:actions>
                @adminroute('admin.customers.addresses.index')<a href="{{ route('admin.customers.addresses.index', $customer) }}" class="btn btn-light">
                    <i class="ph ph-arrow-left me-1"></i>
                    Back
                </a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>


        @adminroute('admin.customers.addresses.store')<form action="{{ route('admin.customers.addresses.store', $customer) }}" method="POST">
            @csrf

            <div class="card">
                <div class="card-header">
                    <h5>Address Information</h5>
                </div>

                <div class="card-body">
                    <div class="row">

                        <div class="col-md-6 mb-3">
                            <label for="fld-type" class="form-label">Address Type</label>
                            <select id="fld-type" name="type" class="form-select @error('type') is-invalid @enderror">
                                <option value="shipping" @selected(old('type', 'shipping') === 'shipping')>Shipping</option>
                                <option value="billing" @selected(old('type') === 'billing')>Billing</option>
                            </select>
                            @error('type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-name" class="form-label">Full Name</label>
                            <input id="fld-name" type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name') }}" placeholder="Rahul Sharma">
                            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-phone" class="form-label">Phone</label>
                            <input id="fld-phone" type="text" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone') }}" placeholder="+91 9876543210">
                            @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-pincode" class="form-label">Pincode</label>
                            <input id="fld-pincode" type="text" name="pincode" class="form-control @error('pincode') is-invalid @enderror" value="{{ old('pincode') }}" placeholder="380015">
                            @error('pincode') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-12 mb-3">
                            <label for="fld-address-line-1" class="form-label">Address Line 1</label>
                            <input id="fld-address-line-1" type="text" name="address_line_1" class="form-control @error('address_line_1') is-invalid @enderror" value="{{ old('address_line_1') }}" placeholder="House / Flat / Building">
                            @error('address_line_1') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-12 mb-3">
                            <label for="fld-address-line-2" class="form-label">Address Line 2</label>
                            <input id="fld-address-line-2" type="text" name="address_line_2" class="form-control @error('address_line_2') is-invalid @enderror" value="{{ old('address_line_2') }}" placeholder="Area / Landmark">
                            @error('address_line_2') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-4 mb-3">
                            <label for="fld-city" class="form-label">City</label>
                            <input id="fld-city" type="text" name="city" class="form-control @error('city') is-invalid @enderror" value="{{ old('city') }}" placeholder="Ahmedabad">
                            @error('city') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-4 mb-3">
                            <label for="fld-state" class="form-label">State</label>
                            <input id="fld-state" type="text" name="state" class="form-control @error('state') is-invalid @enderror" value="{{ old('state') }}" placeholder="Gujarat">
                            @error('state') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-4 mb-3">
                            <label for="fld-country" class="form-label">Country</label>
                            <input id="fld-country" type="text" name="country" class="form-control @error('country') is-invalid @enderror" value="{{ old('country', 'India') }}">
                            @error('country') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-is-default" class="form-label">Default Address</label>
                            <select id="fld-is-default" name="is_default" class="form-select @error('is_default') is-invalid @enderror">
                                <option value="0" @selected(old('is_default', '0') === '0')>No</option>
                                <option value="1" @selected(old('is_default') === '1')>Yes</option>
                            </select>
                            @error('is_default') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                    </div>

                    <div class="text-end">
                        @adminroute('admin.customers.addresses.index')<a href="{{ route('admin.customers.addresses.index', $customer) }}" class="btn btn-light">Cancel</a>@endadminroute
                        <button type="submit" class="btn btn-primary">
                            <i class="ph ph-floppy-disk me-1"></i>
                            Save Address
                        </button>
                    </div>
                </div>
            </div>

        </form>@endadminroute

    </main>
</x-admin-layout>