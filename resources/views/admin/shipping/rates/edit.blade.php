<x-admin-layout title="Edit Shipping Rate">

<main id="ap-main" class="pc-container-edit">

    <x-admin.breadcrumb :items="[
        ['label' => 'Shipping'],
        ['label' => 'Rates', 'url' => route('admin.shipping.rates.index')],
        ['label' => 'Edit Rate'],
    ]" />
    <x-admin.page-header title="Edit Shipping Rate" subtitle="Update shipping charge details">
        <x-slot:actions>
            @adminroute('admin.shipping.rates.index')<a href="{{ route('admin.shipping.rates.index') }}" class="btn btn-light">
                <i class="ph ph-arrow-left me-1"></i>
                Back
            </a>@endadminroute
        </x-slot:actions>
    </x-admin.page-header>


    @include('admin.partials.alerts')

    <x-admin.form-card title="Rate Information" action="{{ route('admin.shipping.rates.update', $rate) }}" method="PUT">
        <x-slot:actions>
            @adminroute('admin.shipping.rates.index')<a href="{{ route('admin.shipping.rates.index') }}" class="btn btn-light">Cancel</a>@endadminroute

            <button type="submit" class="btn btn-primary">
                <i class="ph ph-floppy-disk me-1"></i>
                Update Rate
            </button>
        </x-slot:actions>

        <div class="row">

            <div class="col-md-6 mb-3">
                <label for="fld-shipping-zone-id" class="form-label">Shipping Zone <span class="text-danger">*</span></label>
                <select id="fld-shipping-zone-id" name="shipping_zone_id" class="form-select @error('shipping_zone_id') is-invalid @enderror">
                    <option value="">Select Zone</option>
                    @foreach ($zones as $zone)
                        <option value="{{ $zone->id }}" @selected((int) old('shipping_zone_id', $rate->shipping_zone_id) === $zone->id)>
                            {{ $zone->name }}
                        </option>
                    @endforeach
                </select>
                @error('shipping_zone_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-3 mb-3">
                <label for="fld-min-weight" class="form-label">Min Weight</label>
                <input id="fld-min-weight" type="number" step="0.01" name="min_weight" class="form-control @error('min_weight') is-invalid @enderror" value="{{ old('min_weight', $rate->min_weight) }}">
                @error('min_weight') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-3 mb-3">
                <label for="fld-max-weight" class="form-label">Max Weight</label>
                <input id="fld-max-weight" type="number" step="0.01" name="max_weight" class="form-control @error('max_weight') is-invalid @enderror" value="{{ old('max_weight', $rate->max_weight) }}">
                @error('max_weight') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label for="fld-shipping-charge" class="form-label">Shipping Charge <span class="text-danger">*</span></label>
                <input id="fld-shipping-charge" type="number" step="0.01" name="shipping_charge" class="form-control @error('shipping_charge') is-invalid @enderror" value="{{ old('shipping_charge', $rate->shipping_charge) }}">
                @error('shipping_charge') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label for="fld-free-shipping-above" class="form-label">Free Shipping Above</label>
                <input id="fld-free-shipping-above" type="number" step="0.01" name="free_shipping_above" class="form-control @error('free_shipping_above') is-invalid @enderror" value="{{ old('free_shipping_above', $rate->free_shipping_above) }}">
                @error('free_shipping_above') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label for="fld-status" class="form-label">Status</label>
                <select id="fld-status" name="status" class="form-select @error('status') is-invalid @enderror">
                    <option value="active" @selected(old('status', $rate->status) === 'active')>Active</option>
                    <option value="inactive" @selected(old('status', $rate->status) === 'inactive')>Inactive</option>
                </select>
                @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

        </div>
    </x-admin.form-card>

</main>

</x-admin-layout>
