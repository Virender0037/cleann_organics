<x-admin-layout title="Edit role">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Administration'], ['label' => 'Roles', 'url' => route('admin.administration.roles.index')], ['label' => 'Edit role']]" />
    <x-admin.page-header title="Edit role" subtitle="Tick what people with this role may do" />
    @include('admin.partials.alerts')

    <x-admin.form-card title="Role" :action="route('admin.administration.roles.update', $role)" method="PUT">
        @include('admin.administration.roles._form')
        <x-slot:actions>
            <a href="{{ route('admin.administration.roles.index') }}" class="btn btn-light">Cancel</a>
            <button type="submit" class="btn btn-primary">Save role</button>
        </x-slot:actions>
    </x-admin.form-card>

    @adminroute('admin.administration.roles.destroy')
    <x-admin.form-card title="Delete this role" :action="route('admin.administration.roles.destroy', $role)" method="DELETE">
        <p>Only possible when no staff member has it.</p>
        @include('admin.administration.users._confirm', ['id' => 'delete'])
        <x-slot:actions><button type="submit" class="btn btn-danger">Delete role</button></x-slot:actions>
    </x-admin.form-card>
    @endadminroute
</main>
</x-admin-layout>
