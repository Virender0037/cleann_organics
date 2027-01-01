<x-admin-layout title="Weights and sizes">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Catalog'], ['label' => 'Variants', 'url' => route('admin.catalog.variants.index')], ['label' => 'Weights and sizes']]" />
    <x-admin.page-header title="Weights and sizes" subtitle="{{ $ready }} of {{ $variants->count() }} variants are ready for courier booking">
        <x-slot:actions>
            @adminroute('admin.catalog.variants.shipping.export')<a href="{{ route('admin.catalog.variants.shipping.export') }}" class="btn btn-light-secondary"><i class="ph ph-download-simple me-1"></i>Download as CSV</a>@endadminroute
        </x-slot:actions>
    </x-admin.page-header>

    @include('admin.partials.alerts')

    @if (session('shipping_problems'))
        <div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach (session('shipping_problems') as $problem)<li>{{ $problem }}</li>@endforeach</ul></div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach (array_unique($errors->all()) as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="card mb-4"><div class="card-body">
        <p class="mb-0">Measure each product <strong>packed for sending</strong>: weight in kilograms (250 g is 0.25), size in centimetres. An empty box changes nothing. The figures fill in the booking form of an order; the parcel you actually send is still confirmed there.</p>
    </div></div>

    @adminroute('admin.catalog.variants.shipping.import')<div class="card mb-4"><div class="card-body">
        <form action="{{ route('admin.catalog.variants.shipping.import') }}" method="POST" enctype="multipart/form-data" class="row g-2 align-items-end" data-once>
            @csrf
            <div class="col-md-8">
                <label for="fld-file" class="form-label">Or fill in the downloaded file and upload it (CSV or XLSX)</label>
                <input id="fld-file" type="file" name="file" class="form-control" accept=".csv,.xlsx" required>
            </div>
            <div class="col-md-4 d-grid"><button type="submit" class="btn btn-light-primary"><i class="ph ph-upload-simple me-1"></i>Upload</button></div>
        </form>
    </div></div>@endadminroute

    @adminroute('admin.catalog.variants.shipping.update')<form action="{{ route('admin.catalog.variants.shipping.update') }}" method="POST" data-once>
        @csrf
        @method('PUT')
    @php($editable = true)@endadminroute
        <div class="card">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th scope="col">Product</th><th scope="col">SKU</th><th scope="col">Weight (kg)</th><th scope="col">Length (cm)</th><th scope="col">Width (cm)</th><th scope="col">Height (cm)</th><th scope="col">Ready</th></tr></thead>
                    <tbody>
                    @foreach ($variants as $variant)
                        @php($name = $variant->product->name.($variant->variant_name ? ' · '.$variant->variant_name : ''))
                        @php($missing = \App\Http\Controllers\Admin\VariantShippingController::missing($variant))
                        <tr>
                            <td style="min-width:220px;">{{ $name }}@if ($variant->status !== 'active') <x-admin.status-badge status="inactive" />@endif</td>
                            <td class="text-nowrap">{{ $variant->sku }}</td>
                            @foreach (['weight' => ['Weight in kg', '0.01', 32], 'length_cm' => ['Length in cm', '0.1', 500], 'width_cm' => ['Width in cm', '0.1', 500], 'height_cm' => ['Height in cm', '0.1', 500]] as $field => [$label, $step, $max])
                                <td><input type="number" step="{{ $step }}" min="0" max="{{ $max }}" name="variants[{{ $variant->id }}][{{ $field }}]" value="{{ old("variants.{$variant->id}.{$field}", $variant->$field === null ? '' : (float) $variant->$field) }}" aria-label="{{ $label }}, {{ $name }}" class="form-control form-control-sm @error("variants.{$variant->id}.{$field}") is-invalid @enderror" style="min-width:84px;" @readonly(! ($editable ?? false))></td>
                            @endforeach
                            <td>@if ($missing === [])<x-admin.status-badge status="active" label="Ready" />@else<x-admin.status-badge status="pending" :label="'No '.implode(', ', $missing)" />@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @adminroute('admin.catalog.variants.shipping.update')<div class="card-footer text-end"><button type="submit" class="btn btn-primary">Save all</button></div>@endadminroute
        </div>
    @if ($editable ?? false)</form>@endif
</main>
</x-admin-layout>
