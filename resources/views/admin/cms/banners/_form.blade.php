@php
    use App\Models\HomeBanner;
    use Illuminate\Support\Facades\Storage;

    $b = $banner ?? null;
    $isHero = $section === HomeBanner::SECTION_HERO;
    $isPromo = $section === HomeBanner::SECTION_SHOP_PROMO;
    $isBenefit = $section === HomeBanner::SECTION_BENEFIT;
    $needsImage = in_array($section, HomeBanner::IMAGE_SECTIONS, true);
    $currentImage = ($b?->image && Storage::disk('public')->exists($b->image)) ? Storage::url($b->image) : null;
    $currentMobile = ($b?->mobile_image && Storage::disk('public')->exists($b->mobile_image)) ? Storage::url($b->mobile_image) : null;
    $type = old('link_type', $b?->link_type ?? ($isHero ? 'category' : 'none'));
    $selectedIcon = old('icon', $b?->icon);
@endphp

<input type="hidden" name="section" value="{{ $section }}">

<div class="card mb-4">
    <div class="card-header"><h5>{{ $isHero ? 'Slide' : ($isPromo ? 'Promo banner' : 'Benefit card') }}</h5></div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="fld-title" class="form-label">Title {{ $isBenefit ? '*' : '' }}</label>
                <input id="fld-title" type="text" name="title" class="form-control @error('title') is-invalid @enderror" value="{{ old('title', $b?->title) }}" maxlength="255" {{ $isBenefit ? 'required' : '' }}>
                @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6 mb-3">
                <label for="fld-subtitle" class="form-label">{{ $isBenefit ? 'Description' : 'Subtitle' }}</label>
                <input id="fld-subtitle" type="text" name="subtitle" class="form-control @error('subtitle') is-invalid @enderror" value="{{ old('subtitle', $b?->subtitle) }}" maxlength="255">
                @error('subtitle') <div class="invalid-feedback">{{ $message }}</div> @enderror
                @if ($isPromo)
                    <div class="form-text">Optional. Title/subtitle show as a caption under the image; leave both empty for an image-only banner. Never state an offer that is not really configured.</div>
                @endif
                @if ($isBenefit)
                    <div class="form-text">Use <code>{free_shipping_threshold}</code> to insert the live free-shipping amount (Settings → Storefront &amp; Offers), e.g. “Free Shipping on Orders Above ₹{free_shipping_threshold}”.</div>
                @endif
            </div>
            @if ($isHero)
                <div class="col-md-3 mb-3">
                    <label for="fld-text-position" class="form-label">Text card side</label>
                    <select id="fld-text-position" name="text_position" class="form-select @error('text_position') is-invalid @enderror">
                        <option value="left" @selected(old('text_position', $b?->text_position ?? 'left') === 'left')>Left</option>
                        <option value="right" @selected(old('text_position', $b?->text_position ?? 'left') === 'right')>Right</option>
                    </select>
                    @error('text_position') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="form-text">Put it on the side away from the photo's subject. Leave title, subtitle and button empty to show the image only.</div>
                </div>
            @endif
            @if ($isHero || $isPromo)
                <div class="col-md-3 mb-3">
                    <label for="fld-button-text" class="form-label">Button text</label>
                    <input id="fld-button-text" type="text" name="button_text" class="form-control @error('button_text') is-invalid @enderror" value="{{ old('button_text', $b?->button_text) }}" maxlength="60" placeholder="Shop Now">
                    @error('button_text') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="form-text">Optional. {{ $isHero ? 'The whole slide is clickable either way.' : 'Shown only when the banner links somewhere.' }}</div>
                </div>
            @endif
            <div class="col-md-3 mb-3">
                <label for="fld-sort-order" class="form-label">Sort order</label>
                <input id="fld-sort-order" type="number" min="0" name="sort_order" class="form-control @error('sort_order') is-invalid @enderror" value="{{ old('sort_order', $b?->sort_order ?? 0) }}">
                @error('sort_order') <div class="invalid-feedback">{{ $message }}</div> @enderror
                <div class="form-text">Lowest number shows first.</div>
            </div>
            <div class="col-md-3 mb-3">
                <label for="fld-status" class="form-label">Status *</label>
                <select id="fld-status" name="status" class="form-select">
                    <option value="active" @selected(old('status', $b?->status ?? 'active') === 'active')>Active</option>
                    <option value="inactive" @selected(old('status', $b?->status) === 'inactive')>Inactive</option>
                </select>
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><h5>{{ $needsImage ? 'Images' : 'Icon / image' }}</h5></div>
    <div class="card-body">
        <div class="row">
            @if ($isBenefit)
                <div class="col-12 mb-3">
                    <label class="form-label">Icon</label>
                    <div class="d-flex flex-wrap gap-3">
                        <label class="d-flex flex-column align-items-center border rounded p-2" style="cursor:pointer;min-width:84px">
                            <input type="radio" name="icon" value="" @checked(! $selectedIcon)>
                            <span class="small mt-1">None</span>
                        </label>
                        @foreach (HomeBanner::ICONS as $key => $iconLabel)
                            <label class="d-flex flex-column align-items-center border rounded p-2" style="cursor:pointer;min-width:84px">
                                <input type="radio" name="icon" value="{{ $key }}" @checked($selectedIcon === $key)>
                                <span class="text-success my-1"><x-frontend.benefit-icon :name="$key" :size="30" /></span>
                                <span class="small text-center">{{ $iconLabel }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('icon') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                    <div class="form-text">An uploaded image below replaces the icon on the storefront.</div>
                </div>
            @endif

            <div class="col-md-6 mb-3">
                <label for="fld-image" class="form-label">{{ $needsImage ? 'Desktop image '.($b ? '' : '*') : 'Custom image (optional)' }}</label>
                <input id="fld-image" type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control @error('image') is-invalid @enderror" {{ ($needsImage && ! $currentImage) ? 'required' : '' }}>
                @error('image') <div class="invalid-feedback">{{ $message }}</div> @enderror
                <div class="form-text">
                    {{ $isPromo ? 'Shown in the Shop sidebar in a fixed frame of about 312 × 295 (roughly square), cropped from the centre to fill it — never stretched. Recommended 624 × 590 px, important content kept in the middle.' : ($isHero ? 'Any wide image works (16:9 or wider, e.g. 1920×1080). The slideshow frame follows the FIRST slide’s proportions and never stretches text or images, so upload every slide at the same ratio.' : 'Small square image, about 96×96 px.') }} JPG/PNG/WebP, max 4 MB. Uploading a new file replaces the current one.
                </div>
                @if ($currentImage)
                    <img src="{{ $currentImage }}" alt="{{ $b->alt_text }}" class="mt-2 rounded border d-block" style="max-height:90px;max-width:100%">
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" name="remove_image" value="1" id="remove_image">
                        <label class="form-check-label" for="remove_image">Remove current image</label>
                    </div>
                @elseif ($b?->image)
                    <div class="text-warning small mt-2">The stored file is missing on disk — the storefront shows a fallback. Upload a new image.</div>
                @endif
            </div>

            @if ($isHero)
                <div class="col-md-6 mb-3">
                    <label for="fld-mobile-image" class="form-label">Mobile image</label>
                    <input id="fld-mobile-image" type="file" name="mobile_image" accept="image/jpeg,image/png,image/webp" class="form-control @error('mobile_image') is-invalid @enderror">
                    @error('mobile_image') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="form-text">Optional taller crop, about 960×1200 px. Falls back to the desktop image.</div>
                    @if ($currentMobile)
                        <img src="{{ $currentMobile }}" alt="" class="mt-2 rounded border d-block" style="max-height:90px;max-width:100%">
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" name="remove_mobile_image" value="1" id="remove_mobile_image">
                            <label class="form-check-label" for="remove_mobile_image">Remove current mobile image</label>
                        </div>
                    @endif
                </div>
            @endif

            <div class="col-md-12 mb-3">
                <label for="fld-alt-text" class="form-label">Image alt text</label>
                <input id="fld-alt-text" type="text" name="alt_text" class="form-control @error('alt_text') is-invalid @enderror" value="{{ old('alt_text', $b?->alt_text) }}" maxlength="255" placeholder="Describe the image for screen readers and SEO">
                @error('alt_text') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><h5>Click destination</h5></div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-4 mb-3">
                <label for="fld-link-type" class="form-label">Links to *</label>
                <select id="fld-link-type" name="link_type" id="link_type" class="form-select @error('link_type') is-invalid @enderror">
                    @unless ($isHero)
                        <option value="none" @selected($type === 'none')>Nothing (not clickable)</option>
                    @endunless
                    <option value="product" @selected($type === 'product')>A product</option>
                    <option value="category" @selected($type === 'category')>A category</option>
                    <option value="tag" @selected($type === 'tag')>A collection (tag)</option>
                    <option value="url" @selected($type === 'url')>Custom URL / page</option>
                </select>
                @error('link_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-8 mb-3 link-target" data-type="product">
                <label for="fld-product-id" class="form-label">Product</label>
                <select id="fld-product-id" name="product_id" class="form-select @error('product_id') is-invalid @enderror">
                    <option value="">— choose —</option>
                    @foreach ($products as $p) <option value="{{ $p->id }}" @selected((int) old('product_id', $b?->product_id) === $p->id)>{{ $p->name }}</option> @endforeach
                </select>
                @error('product_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-8 mb-3 link-target" data-type="category">
                <label for="fld-category-id" class="form-label">Category</label>
                <select id="fld-category-id" name="category_id" class="form-select @error('category_id') is-invalid @enderror">
                    <option value="">— choose —</option>
                    @foreach ($categories as $c) <option value="{{ $c->id }}" @selected((int) old('category_id', $b?->category_id) === $c->id)>{{ $c->name }}</option> @endforeach
                </select>
                @error('category_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-8 mb-3 link-target" data-type="tag">
                <label for="fld-tag-id" class="form-label">Collection (tag)</label>
                <select id="fld-tag-id" name="tag_id" class="form-select @error('tag_id') is-invalid @enderror">
                    <option value="">— choose —</option>
                    @foreach ($tags as $t) <option value="{{ $t->id }}" @selected((int) old('tag_id', $b?->tag_id) === $t->id)>{{ $t->name }}</option> @endforeach
                </select>
                @error('tag_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-8 mb-3 link-target" data-type="url">
                <label for="fld-link-url" class="form-label">URL or path</label>
                <input id="fld-link-url" type="text" name="link_url" class="form-control @error('link_url') is-invalid @enderror" value="{{ old('link_url', $b?->link_url) }}" placeholder="/shop?max_price=99">
                @error('link_url') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-12 link-target-any">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="opens_new_tab" value="1" id="opens_new_tab" @checked(old('opens_new_tab', $b?->opens_new_tab))>
                    <label class="form-check-label" for="opens_new_tab">Open in a new tab</label>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        var select = document.getElementById('link_type');
        function sync() {
            document.querySelectorAll('.link-target').forEach(function (el) {
                el.style.display = el.dataset.type === select.value ? '' : 'none';
            });
            var any = document.querySelector('.link-target-any');
            if (any) { any.style.display = select.value === 'none' ? 'none' : ''; }
        }
        select.addEventListener('change', sync);
        sync();
    })();
</script>
