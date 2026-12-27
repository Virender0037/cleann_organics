<x-admin-layout title="Add Coupon">
    <main id="ap-main" class="pc-container-edit">

        <x-admin.breadcrumb :items="[
            ['label' => 'Sales'],
            ['label' => 'Coupons', 'url' => route('admin.sales.coupons.index')],
            ['label' => 'Add Coupon'],
        ]" />
        <x-admin.page-header title="Add Coupon" subtitle="Create a new discount coupon">
            <x-slot:actions>
                @adminroute('admin.sales.coupons.index')<a href="{{ route('admin.sales.coupons.index') }}" class="btn btn-light">
                    <i class="ph ph-arrow-left me-1"></i>
                    Back
                </a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>


        @adminroute('admin.sales.coupons.store')<form action="{{ route('admin.sales.coupons.store') }}" method="POST">
            @csrf

            <div class="card">
                <div class="card-header">
                    <h5>Coupon Information</h5>
                </div>

                <div class="card-body">
                    <div class="row">

                        <div class="col-md-6 mb-3">
                            <label for="fld-code" class="form-label">Coupon Code <span class="text-danger">*</span></label>
                            <input id="fld-code" type="text" name="code" class="form-control @error('code') is-invalid @enderror" value="{{ old('code') }}" placeholder="WELCOME10">
                            @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-type" class="form-label">Discount Type</label>
                            <select id="fld-type" name="type" class="form-select @error('type') is-invalid @enderror">
                                <option value="percentage" @selected(old('type', 'percentage') === 'percentage')>Percentage</option>
                                <option value="fixed" @selected(old('type') === 'fixed')>Fixed Amount</option>
                            </select>
                            @error('type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-value" class="form-label">Discount Value <span class="text-danger">*</span></label>
                            <input id="fld-value" type="number" step="0.01" name="value" class="form-control @error('value') is-invalid @enderror" value="{{ old('value') }}" placeholder="10">
                            @error('value') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-minimum-order-amount" class="form-label">Minimum Order Amount</label>
                            <input id="fld-minimum-order-amount" type="number" step="0.01" name="minimum_order_amount" class="form-control @error('minimum_order_amount') is-invalid @enderror" value="{{ old('minimum_order_amount', 0) }}" placeholder="500">
                            @error('minimum_order_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-maximum-discount-amount" class="form-label">Maximum Discount Amount</label>
                            <input id="fld-maximum-discount-amount" type="number" step="0.01" name="maximum_discount_amount" class="form-control @error('maximum_discount_amount') is-invalid @enderror" value="{{ old('maximum_discount_amount') }}" placeholder="100">
                            @error('maximum_discount_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-usage-limit" class="form-label">Usage Limit</label>
                            <input id="fld-usage-limit" type="number" name="usage_limit" class="form-control @error('usage_limit') is-invalid @enderror" value="{{ old('usage_limit') }}" placeholder="Leave blank for unlimited">
                            @error('usage_limit') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-start-date" class="form-label">Start Date <span class="text-danger">*</span></label>
                            <input id="fld-start-date" type="date" name="start_date" class="form-control @error('start_date') is-invalid @enderror" value="{{ old('start_date') }}">
                            @error('start_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-end-date" class="form-label">End Date <span class="text-danger">*</span></label>
                            <input id="fld-end-date" type="date" name="end_date" class="form-control @error('end_date') is-invalid @enderror" value="{{ old('end_date') }}">
                            @error('end_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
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

                    <div class="text-end">
                        @adminroute('admin.sales.coupons.index')<a href="{{ route('admin.sales.coupons.index') }}" class="btn btn-light">
                            Cancel
                        </a>@endadminroute

                        <button type="submit" class="btn btn-primary">
                            <i class="ph ph-floppy-disk me-1"></i>
                            Create Coupon
                        </button>
                    </div>
                </div>
            </div>

        </form>@endadminroute

    </main>
</x-admin-layout>