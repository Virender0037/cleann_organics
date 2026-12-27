@php $label = \App\Models\HomeBanner::SECTION_LABELS[$section]; @endphp
<x-admin-layout :title="'Add — '.$label">
    <main id="ap-main" class="pc-container-edit">
        <x-admin.breadcrumb :items="[['label' => 'CMS'], ['label' => $label, 'url' => route('admin.cms.banners.index', ['section' => $section])], ['label' => 'Add']]" />
        <x-admin.page-header :title="'Add — '.$label" subtitle="Appears on the homepage once it is Active" />
        @include('admin.partials.alerts')

        @adminroute('admin.cms.banners.store')<form action="{{ route('admin.cms.banners.store') }}" method="POST" enctype="multipart/form-data">
            @csrf
            @include('admin.cms.banners._form')
            <button type="submit" class="btn btn-primary">Save</button>
            @adminroute('admin.cms.banners.index')<a href="{{ route('admin.cms.banners.index', ['section' => $section]) }}" class="btn btn-light">Cancel</a>@endadminroute
        </form>@endadminroute
    </main>
</x-admin-layout>
