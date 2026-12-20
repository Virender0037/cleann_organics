<x-admin-layout title="General Settings">

<main id="ap-main" class="pc-container-edit">

    <x-admin.breadcrumb :items="[['label' => 'Settings'], ['label' => 'General']]" />
    <x-admin.page-header title="General Settings" subtitle="Manage basic website and company information" />


    @include('admin.partials.alerts')

    <x-admin.form-card title="General Information" action="{{ route('admin.settings.general.update') }}" method="PUT" enctype="multipart/form-data">
        <x-slot:actions>
            <button type="submit" class="btn btn-primary">
                <i class="ph ph-floppy-disk me-1"></i>
                Save Settings
            </button>
        </x-slot:actions>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="fld-site-name" class="form-label">Site Name <span class="text-danger">*</span></label>
                <input id="fld-site-name" type="text" name="site_name" class="form-control @error('site_name') is-invalid @enderror" value="{{ old('site_name', $settings['site_name'] ?? '') }}">
                @error('site_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label for="fld-company-name" class="form-label">Company Name</label>
                <input id="fld-company-name" type="text" name="company_name" class="form-control @error('company_name') is-invalid @enderror" value="{{ old('company_name', $settings['company_name'] ?? '') }}">
                @error('company_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label for="fld-company-email" class="form-label">Company Email</label>
                <input id="fld-company-email" type="email" name="company_email" class="form-control @error('company_email') is-invalid @enderror" value="{{ old('company_email', $settings['company_email'] ?? '') }}">
                @error('company_email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label for="fld-company-phone" class="form-label">Company Phone</label>
                <input id="fld-company-phone" type="text" name="company_phone" class="form-control @error('company_phone') is-invalid @enderror" value="{{ old('company_phone', $settings['company_phone'] ?? '') }}">
                @error('company_phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-6 mb-3">
                <label for="fld-gst-number" class="form-label">GST Number</label>
                <input id="fld-gst-number" type="text" name="gst_number" class="form-control @error('gst_number') is-invalid @enderror" value="{{ old('gst_number', $settings['gst_number'] ?? '') }}" placeholder="Enter GST number">
                @error('gst_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-12 mb-3">
                <label for="fld-company-address" class="form-label">Company Address</label>
                <textarea id="fld-company-address" name="company_address" class="form-control @error('company_address') is-invalid @enderror" rows="3">{{ old('company_address', $settings['company_address'] ?? '') }}</textarea>
                @error('company_address') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-4 mb-3">
                <label for="fld-timezone" class="form-label">Timezone</label>
                <select id="fld-timezone" name="timezone" class="form-select @error('timezone') is-invalid @enderror">
                    <option value="Asia/Kolkata" @selected(old('timezone', $settings['timezone'] ?? 'Asia/Kolkata') === 'Asia/Kolkata')>Asia/Kolkata</option>
                    <option value="UTC" @selected(old('timezone', $settings['timezone'] ?? '') === 'UTC')>UTC</option>
                </select>
                @error('timezone') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-4 mb-3">
                <label for="fld-currency" class="form-label">Currency</label>
                <select id="fld-currency" name="currency" class="form-select @error('currency') is-invalid @enderror">
                    <option value="INR" @selected(old('currency', $settings['currency'] ?? 'INR') === 'INR')>INR ₹</option>
                    <option value="USD" @selected(old('currency', $settings['currency'] ?? '') === 'USD')>USD $</option>
                </select>
                @error('currency') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-4 mb-3">
                <label for="fld-language" class="form-label">Language</label>
                <select id="fld-language" name="language" class="form-select @error('language') is-invalid @enderror">
                    <option value="en" @selected(old('language', $settings['language'] ?? 'en') === 'en')>English</option>
                    <option value="hi" @selected(old('language', $settings['language'] ?? '') === 'hi')>Hindi</option>
                </select>
                @error('language') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

        </div>

        <h5 class="mt-2 mb-1">Logos</h5>
        <p class="form-text mb-3">
            Header and footer logos are independent. Margins around the artwork are trimmed automatically and very large
            files are scaled down; the image is never stretched or cropped.
        </p>
        <div class="row">
            @include('admin.settings.general._image-field', [
                'field' => 'header_logo', 'label' => 'Header Logo', 'current' => $settings['header_logo'] ?? null,
                'help' => 'Shown in the header on a white background. Recommended: a wide logo, about 600 × 150 px (4:1), transparent PNG or WebP, max 2 MB.',
                'fallbackNote' => 'the default logo is used', 'removable' => true,
            ])
            @include('admin.settings.general._image-field', [
                'field' => 'footer_logo', 'label' => 'Footer Logo', 'current' => $settings['footer_logo'] ?? null,
                'help' => 'Shown on the dark footer, so use a light/white version. Recommended: about 600 × 150 px (4:1), transparent PNG or WebP, max 2 MB.',
                'fallbackNote' => 'the default logo is used, on a white card', 'removable' => true, 'previewBg' => '#1a1a1a',
            ])
            @include('admin.settings.general._image-field', [
                'field' => 'logo', 'label' => 'Default Logo', 'current' => $settings['logo'] ?? null,
                'help' => 'Used on printed orders and wherever no header/footer logo is uploaded. PNG, JPEG or WebP, max 2 MB.',
                'fallbackNote' => 'the bundled logo is used', 'removable' => false,
            ])
            @include('admin.settings.general._image-field', [
                'field' => 'favicon', 'label' => 'Favicon', 'current' => $settings['favicon'] ?? null,
                'help' => 'Square image, at least 48 × 48 px (512 × 512 recommended). PNG, JPEG or WebP, max 1 MB.',
                'fallbackNote' => 'the bundled favicon is used', 'removable' => false,
            ])
        </div>

        <h5 class="mt-2 mb-1">Page Images</h5>
        <div class="row">
            @include('admin.settings.general._image-field', [
                'field' => 'faq_image', 'label' => 'FAQ Page Image', 'current' => $settings['faq_image'] ?? null,
                'help' => 'Shown beside the FAQs in a fixed frame — 4:5 portrait on desktop, 4:3 on phones — cropped from the centre to fill it, never stretched. Recommended: 800 × 1000 px or larger, subject centred. PNG, JPEG or WebP, max 4 MB.',
                'fallbackNote' => 'the default illustration is used', 'removable' => true,
            ])
        </div>
    </x-admin.form-card>

</main>

</x-admin-layout>
