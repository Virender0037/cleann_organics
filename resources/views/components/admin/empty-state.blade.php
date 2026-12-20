@props(['icon' => null])

<div {{ $attributes->class("admin-empty-state") }}>
    @if ($icon)
        <i class="{{ $icon }}" aria-hidden="true"></i>
    @endif
    {{ $slot }}
</div>
