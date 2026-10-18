{{-- Comparison price (MRP) card for the variant create/edit forms. $variant is null on create. --}}
@php
    $mrpEnabled = (bool) old('mrp_enabled', $variant?->mrp_enabled ?? false);
@endphp
<div class="card mb-4">
    <div class="card-header">
        <h5>Comparison Price (MRP)</h5>
    </div>
    <div class="card-body">
        <p class="form-text mt-0 mb-3">
            Optional. Shown struck through next to the selling price with the discount, e.g. <strong>53% OFF <del>₹399</del> ₹189</strong>.
            Display only: customers are always charged the selling price above. Use a genuine reference price (printed MRP) —
            never an inflated amount.
        </p>
        <div class="row align-items-end">
            <div class="col-md-4 mb-3">
                <div class="form-check form-switch">
                    <input type="hidden" name="mrp_enabled" value="0">
                    <input class="form-check-input" type="checkbox" role="switch" id="mrp_enabled" name="mrp_enabled" value="1" @checked($mrpEnabled)>
                    <label class="form-check-label" for="mrp_enabled">Show comparison price</label>
                </div>
                @error('mrp_enabled') <div class="text-danger small">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label" for="mrp">Comparison Price / MRP (₹)</label>
                <input type="number" step="0.01" min="0.01" max="9999999.99" id="mrp" name="mrp" class="form-control @error('mrp') is-invalid @enderror"
                    value="{{ old('mrp', $variant?->mrp) }}" placeholder="399.00" aria-describedby="mrp-preview">
                @error('mrp') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-4 mb-3">
                <div id="mrp-preview" class="small text-muted" aria-live="polite"></div>
            </div>
        </div>
        <div class="form-text">Must be higher than the selling price (the smallest-quantity price). Switching it off keeps the stored value.</div>
    </div>
</div>
<script>
    // Live preview of what the storefront will show — the server re-validates and the storefront re-calculates.
    (function () {
        var form = document.getElementById('mrp').form;
        var preview = document.getElementById('mrp-preview');
        function sellingPrice() {
            var tiered = form.elements.enable_tiered_pricing && form.elements.enable_tiered_pricing.value === '1';
            if (! tiered) {
                return parseFloat(form.elements.single_price.value);
            }
            var tiers = [['single_quantity', 'single_price'], ['standard_quantity', 'standard_price'], ['discount_quantity', 'discount_price']]
                .map(function (pair) { return [parseInt(form.elements[pair[0]].value, 10), parseFloat(form.elements[pair[1]].value)]; })
                .filter(function (tier) { return tier[0] > 0 && ! isNaN(tier[1]); })
                .sort(function (a, b) { return a[0] - b[0] || a[1] - b[1]; });
            return tiers.length ? tiers[0][1] : NaN;
        }
        function render() {
            var on = form.elements.mrp_enabled[1].checked;
            var mrp = parseFloat(form.elements.mrp.value);
            var price = sellingPrice();
            if (! on) { preview.textContent = 'Off: only the selling price is shown.'; preview.className = 'small text-muted'; return; }
            if (isNaN(mrp) || isNaN(price)) { preview.textContent = 'Enter a selling price and an MRP.'; preview.className = 'small text-muted'; return; }
            if (mrp <= price) { preview.textContent = 'MRP must be higher than ₹' + price.toFixed(2) + '.'; preview.className = 'small text-danger'; return; }
            preview.textContent = 'Storefront: ' + Math.round((mrp - price) / mrp * 100) + '% OFF  ₹' + mrp.toFixed(2) + ' → ₹' + price.toFixed(2);
            preview.className = 'small text-success';
        }
        form.addEventListener('input', render);
        form.addEventListener('change', render);
        render();
    })();
</script>
