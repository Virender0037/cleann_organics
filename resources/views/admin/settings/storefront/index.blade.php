<x-admin-layout title="Storefront & Offers">

<main id="ap-main" class="pc-container-edit">

    <x-admin.breadcrumb :items="[['label' => 'Settings'], ['label' => 'Storefront & Offers']]" />
    <x-admin.page-header title="Homepage & offers" subtitle="Free shipping, offers, vouchers, price and rating display, homepage sections" />


    @include('admin.partials.alerts')

    <form action="{{ route('admin.settings.storefront.update') }}" method="POST">
    <fieldset @disabled(! \App\Support\AdminAccess::allowsRoute('admin.settings.storefront.update'))>
        @csrf
        @method('PUT')

        <div class="card mb-4">
            <div class="card-header"><h5>Shipping</h5></div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="fld-free-shipping-threshold" class="form-label">Free shipping threshold (₹) *</label>
                        <input id="fld-free-shipping-threshold" type="number" step="0.01" min="1" name="free_shipping_threshold" class="form-control @error('free_shipping_threshold') is-invalid @enderror" value="{{ old('free_shipping_threshold', app(\App\Services\Storefront\StorefrontSettings::class)->freeShippingThreshold()) }}" required>
                        <div class="form-text">An order of exactly this amount ships free. Applies to merchandise value after coupon discount, before shipping. Prices already include tax. FAQ answers and CMS pages can show this amount with <code>{free_shipping_threshold}</code>.</div>
                        @error('free_shipping_threshold') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="fld-flat-shipping-charge" class="form-label">Flat shipping charge below threshold (₹) *</label>
                        <input id="fld-flat-shipping-charge" type="number" step="0.01" min="1" name="flat_shipping_charge" class="form-control @error('flat_shipping_charge') is-invalid @enderror" value="{{ old('flat_shipping_charge', app(\App\Services\Storefront\StorefrontSettings::class)->flatShippingCharge()) }}" required>
                        <div class="form-text">Used when no shipping zone rate matches the address or weight. Zone rates come first; a zone rate of ₹0 makes that area free.@if (app(\App\Services\Storefront\StorefrontSettings::class)->shippingNeedsSaving()) <strong>These amounts are the built-in ones. Save once to confirm them.</strong>@endif</div>
                        @error('flat_shipping_charge') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h5>Second offer & earned voucher</h5></div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="fld-gift-voucher-threshold" class="form-label">Gift + voucher threshold (₹) *</label>
                        <input id="fld-gift-voucher-threshold" type="number" step="0.01" min="0" name="gift_voucher_threshold" class="form-control @error('gift_voucher_threshold') is-invalid @enderror" value="{{ old('gift_voucher_threshold', $settings['gift_voucher_threshold'] ?? '999') }}" required>
                        @error('gift_voucher_threshold') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="fld-voucher-value" class="form-label">Voucher value (₹) *</label>
                        <input id="fld-voucher-value" type="number" step="0.01" min="1" name="voucher_value" class="form-control @error('voucher_value') is-invalid @enderror" value="{{ old('voucher_value', $settings['voucher_value'] ?? '150') }}" required>
                        @error('voucher_value') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="fld-voucher-min-order" class="form-label">Voucher minimum order (₹)</label>
                        <input id="fld-voucher-min-order" type="number" step="0.01" min="0" name="voucher_min_order" class="form-control @error('voucher_min_order') is-invalid @enderror" value="{{ old('voucher_min_order', $settings['voucher_min_order'] ?? '') }}" placeholder="0 (no minimum)">
                        @error('voucher_min_order') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="fld-voucher-validity-days" class="form-label">Voucher validity (days)</label>
                        <input id="fld-voucher-validity-days" type="number" min="1" name="voucher_validity_days" class="form-control @error('voucher_validity_days') is-invalid @enderror" value="{{ old('voucher_validity_days', $settings['voucher_validity_days'] ?? '') }}" placeholder="365 (default)">
                        @error('voucher_validity_days') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
                <p class="text-muted small mb-0">A single-use voucher is issued to the customer automatically when a qualifying order is marked Delivered. Changes affect vouchers issued from now on.</p>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h5>Social</h5></div>
            <div class="card-body">
                <div class="mb-3">
                    <label for="fld-instagram-url" class="form-label">Instagram profile URL</label>
                    <input id="fld-instagram-url" type="url" name="instagram_url" class="form-control @error('instagram_url') is-invalid @enderror" value="{{ old('instagram_url', $settings['instagram_url'] ?? '') }}" placeholder="https://www.instagram.com/your-handle/">
                    <div class="form-text">Shown on the homepage Instagram section. Leave empty to hide the "Follow us" button.</div>
                    @error('instagram_url') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h5>Product price &amp; rating display</h5></div>
            <div class="card-body">
                <p class="form-text mt-0">Independent switches for product cards and product pages. Switching one off only hides it — stored comparison prices and customer reviews are kept.</p>
                @foreach ([
                    'show_comparison_price' => ['Comparison price / % OFF', 'Shows a variant\'s enabled MRP struck through with the discount, e.g. "53% OFF ₹399 ₹189". MRPs are set per variant (Catalog → Product Variants).'],
                    'show_rating' => ['Product rating', 'Average star rating from approved customer reviews. Products without reviews show no rating.'],
                    'show_rating_count' => ['Rating count', 'Number of approved customer ratings next to the rating.'],
                ] as $key => [$label, $help])
                    @php($on = (string) old($key, ($settings[$key] ?? '') === '' ? '1' : $settings[$key]) === '1')
                    <div class="form-check form-switch mb-3">
                        <input type="hidden" name="{{ $key }}" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="{{ $key }}" name="{{ $key }}" value="1" @checked($on)>
                        <label class="form-check-label fw-semibold" for="{{ $key }}">{{ $label }}</label>
                        <div class="form-text">{{ $help }}</div>
                        @error($key) <div class="text-danger small">{{ $message }}</div> @enderror
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card mb-4" id="home-sections">
            <div class="card-header"><h5>Homepage sections</h5></div>
            <div class="card-body">
                <p class="form-text mt-0">Switch a section off to hide it from the homepage. A section with nothing to show stays hidden even when it is on. The hero and benefits strip are managed under Appearance.</p>
                <div class="ap-switches">
                    @foreach (\App\Services\Storefront\StorefrontSettings::HOME_SECTIONS as $section => $label)
                        @php($key = 'home_show_'.$section)
                        @php($on = (string) old($key, ($settings[$key] ?? '') === '' ? '1' : $settings[$key]) === '1')
                        <div class="form-check form-switch">
                            <input type="hidden" name="{{ $key }}" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" id="{{ $key }}" name="{{ $key }}" value="1" @checked($on)>
                            <label class="form-check-label" for="{{ $key }}">{{ $label }}</label>
                        </div>
                    @endforeach
                </div>
                <p class="form-text mb-0">What each section shows: @adminroute('admin.catalog.products.index')<a href="{{ route('admin.catalog.products.index') }}">@endadminroute Featured, Latest and Best Seller @adminroute('admin.catalog.products.index')</a>@endadminroute are set on the product; collections follow the product's tags.</p>
            </div>
        </div>

        <div class="ap-savebar"><button type="submit" class="btn btn-primary">Save Changes</button></div>
    </fieldset>
    </form>

</main>

</x-admin-layout>
