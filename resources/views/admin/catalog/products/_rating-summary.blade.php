{{-- Read-only: derived from real customer reviews ($reviewStats, grouped by status, from ProductController::edit). --}}
@php
    $approved = $reviewStats->get('approved');
    $approvedCount = (int) ($approved->total ?? 0);
    $pendingCount = (int) ($reviewStats->get('pending')->total ?? 0);
    $storefront = app(\App\Services\Storefront\StorefrontSettings::class);
@endphp
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Customer Rating</h5>
        @adminroute('admin.catalog.reviews.index')<a href="{{ route('admin.catalog.reviews.index') }}" class="small">@endadminroute Manage reviews @adminroute('admin.catalog.reviews.index')</a>@endadminroute
    </div>
    <div class="card-body">
        <div class="row text-center">
            <div class="col-4">
                <div class="fs-4 fw-semibold">{{ $approvedCount ? number_format((float) $approved->average, 1).' ★' : '—' }}</div>
                <div class="text-muted small">Average rating</div>
            </div>
            <div class="col-4">
                <div class="fs-4 fw-semibold">{{ $approvedCount }}</div>
                <div class="text-muted small">Ratings</div>
            </div>
            <div class="col-4">
                <div class="fs-4 fw-semibold">{{ $approvedCount }}</div>
                <div class="text-muted small">Written reviews</div>
            </div>
        </div>
        <p class="form-text mt-3 mb-0">
            Approved reviews only{{ $pendingCount ? ' ('.$pendingCount.' awaiting moderation)' : '' }}. These figures cannot be edited — they come from
            customers with a delivered order. Storefront display:
            rating {{ $storefront->showRating() ? 'shown' : 'hidden' }}, count {{ $storefront->showRatingCount() ? 'shown' : 'hidden' }}
            (@adminroute('admin.settings.storefront.index')<a href="{{ route('admin.settings.storefront.index') }}">@endadminroute Settings → Storefront &amp; Offers @adminroute('admin.settings.storefront.index')</a>@endadminroute).
            {{ $approvedCount ? '' : 'With no approved reviews the storefront shows no rating for this product.' }}
        </p>
    </div>
</div>
