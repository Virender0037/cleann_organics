<x-admin-layout title="Edit staff member">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Administration'], ['label' => 'Staff', 'url' => route('admin.administration.users.index')], ['label' => $user->name]]" />
    <x-admin.page-header title="Edit {{ $user->name }}" />
    @include('admin.partials.alerts')

    <x-admin.form-card title="Account" action="{{ route('admin.administration.users.update', $user) }}" method="PUT">
        @include('admin.administration.users._fields')
        @include('admin.administration.users._confirm', ['id' => 'edit'])
        <x-slot:actions>
            <a href="{{ route('admin.administration.users.show', $user) }}" class="btn btn-light">Cancel</a>
            <button type="submit" class="btn btn-primary">Save</button>
        </x-slot:actions>
    </x-admin.form-card>
</main>
</x-admin-layout>
