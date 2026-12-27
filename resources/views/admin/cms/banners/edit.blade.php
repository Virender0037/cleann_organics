@php $label = \App\Models\HomeBanner::SECTION_LABELS[$section]; @endphp
<x-admin-layout :title="'Edit — '.$label">
    <main id="ap-main" class="pc-container-edit">
        <x-admin.breadcrumb :items="[['label' => 'CMS'], ['label' => $label, 'url' => route('admin.cms.banners.index', ['section' => $section])], ['label' => 'Edit']]" />
        <x-admin.page-header :title="'Edit — '.$label" subtitle="Changes appear on the homepage immediately" />
        @include('admin.partials.alerts')

        @adminroute('admin.cms.banners.update')<form action="{{ route('admin.cms.banners.update', $banner) }}" method="POST" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            @include('admin.cms.banners._form')
            <button type="submit" class="btn btn-primary">Update</button>
            @adminroute('admin.cms.banners.index')<a href="{{ route('admin.cms.banners.index', ['section' => $section]) }}" class="btn btn-light">Cancel</a>@endadminroute
        </form>@endadminroute
    </main>
</x-admin-layout>
