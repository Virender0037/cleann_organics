<x-admin-layout title="Edit Reel">
    <main id="ap-main" class="pc-container-edit">
        <x-admin.breadcrumb :items="[['label' => 'CMS'], ['label' => 'Reels', 'url' => route('admin.cms.reels.index')], ['label' => 'Edit']]" />
        <x-admin.page-header title="Edit Reel" subtitle="Update this shoppable video" />
        @include('admin.partials.alerts')

        @adminroute('admin.cms.reels.update')<form action="{{ route('admin.cms.reels.update', $reel) }}" method="POST" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            @include('admin.cms.reels._form')
            <button type="submit" class="btn btn-primary">Update Reel</button>
            @adminroute('admin.cms.reels.index')<a href="{{ route('admin.cms.reels.index') }}" class="btn btn-light">Cancel</a>@endadminroute
        </form>@endadminroute
    </main>
</x-admin-layout>
