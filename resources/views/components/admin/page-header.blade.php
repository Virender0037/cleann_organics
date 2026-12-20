@props(['title', 'subtitle' => null])

<div class="ap-page-head">
    <div>
        <h1 class="admin-page-title">{{ $title }}</h1>

        @if ($subtitle)
            <p class="admin-page-subtitle">{{ $subtitle }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="ap-page-head__actions">{{ $actions }}</div>
    @endisset
</div>
