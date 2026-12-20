@props(['title' => null])

@include('admin.partials.header', ['title' => $title])
@include('admin.partials.sidebar')
@include('admin.partials.topbar')

{{ $slot }}

@include('admin.partials.footer')
