<x-admin-layout title="Add Reel">
    <main id="ap-main" class="pc-container-edit">
        <x-admin.breadcrumb :items="[['label' => 'CMS'], ['label' => 'Reels', 'url' => route('admin.cms.reels.index')], ['label' => 'Add']]" />
        <x-admin.page-header title="Add Reel" subtitle="A homepage shoppable video linked to a product" />
        @include('admin.partials.alerts')

        @adminroute('admin.cms.reels.store')<form action="{{ route('admin.cms.reels.store') }}" method="POST" enctype="multipart/form-data">
            @csrf
            @include('admin.cms.reels._form')
            <button type="submit" class="btn btn-primary">Save Reel</button>
            @adminroute('admin.cms.reels.index')<a href="{{ route('admin.cms.reels.index') }}" class="btn btn-light">Cancel</a>@endadminroute
        </form>@endadminroute
    </main>
</x-admin-layout>
