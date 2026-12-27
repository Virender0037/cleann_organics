<x-admin-layout title="Add role">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Administration'], ['label' => 'Roles', 'url' => route('admin.administration.roles.index')], ['label' => 'Add role']]" />
    <x-admin.page-header title="Add role" subtitle="Tick what people with this role may do" />
    @include('admin.partials.alerts')

    <x-admin.form-card title="Role" :action="route('admin.administration.roles.store')" method="POST">
        @include('admin.administration.roles._form')
        <x-slot:actions>
            <a href="{{ route('admin.administration.roles.index') }}" class="btn btn-light">Cancel</a>
            <button type="submit" class="btn btn-primary">Create role</button>
        </x-slot:actions>
    </x-admin.form-card>
</main>
</x-admin-layout>
