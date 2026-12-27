{{-- One admin image upload: current preview, replace, optional remove, and the size guidance for its slot.
     Params: $field, $label, $help, $current (stored path|null), $fallbackNote, $removable (bool), $previewBg (css). --}}
@php
    $exists = $current && \Illuminate\Support\Facades\Storage::disk('public')->exists($current);
@endphp
<div class="col-md-6 mb-4">
    <label class="form-label" for="{{ $field }}">{{ $label }}</label>
    <input type="file" id="{{ $field }}" name="{{ $field }}" class="form-control @error($field) is-invalid @enderror"
        accept="image/png,image/jpeg,image/webp" aria-describedby="{{ $field }}-help">
    @error($field) <div class="invalid-feedback">{{ $message }}</div> @enderror
    <div id="{{ $field }}-help" class="form-text">{{ $help }}</div>

    <div class="mt-2 d-flex align-items-center gap-3 flex-wrap">
        @if ($exists)
            <div class="border rounded p-2 d-inline-flex align-items-center justify-content-center"
                style="background: {{ $previewBg ?? '#fff' }}; width: 220px; height: 96px;">
                <img src="{{ storage_image_url($current, asset('images/placeholders/product.svg')) }}" alt="Current {{ strtolower($label) }}"
                    style="max-width: 100%; max-height: 100%; object-fit: contain;">
            </div>
            @if ($removable ?? false)
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" value="1" id="remove_{{ $field }}" name="remove_{{ $field }}" @checked(old('remove_'.$field))>
                    <label class="form-check-label" for="remove_{{ $field }}">Remove ({{ $fallbackNote }})</label>
                </div>
            @endif
        @else
            <span class="text-muted small">No image uploaded{{ ($fallbackNote ?? null) ? ' — '.$fallbackNote : '' }}.</span>
        @endif
    </div>
</div>
