@props(['action'])

<form method="GET" action="{{ $action }}" class="ap-filters">
    {{ $slot }}

    <div class="ap-filters__go">
        @isset($submit)
            {{ $submit }}
        @else
            <button type="submit" class="btn btn-primary">Apply</button>
        @endisset
        @if (collect(request()->query())->except(['page', 'section'])->filter(fn ($value) => filled($value))->isNotEmpty())
            <a href="{{ $action }}" class="btn btn-light-secondary">Clear</a>
        @endif
    </div>
</form>
