@props(['items' => []])

@php($crumbs = array_merge([['label' => 'Dashboard', 'url' => route('admin.dashboard')]], $items))

<nav class="ap-crumbs" aria-label="Breadcrumb">
    <ol>
        @foreach ($crumbs as $crumb)
            <li @if ($loop->last) aria-current="page" @endif>
                @if ($loop->last || empty($crumb['url']))
                    <span>{{ $crumb['label'] }}</span>
                @else
                    <a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
