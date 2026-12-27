<x-admin-layout title="Add staff member">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Administration'], ['label' => 'Staff', 'url' => route('admin.administration.users.index')], ['label' => 'Add']]" />
    <x-admin.page-header title="Add staff member" subtitle="They can sign in to the admin panel straight away" />
    @include('admin.partials.alerts')

    <x-admin.form-card title="Account" action="{{ route('admin.administration.users.store') }}">
        @include('admin.administration.users._fields')
        @include('admin.administration.users._password')
        @include('admin.administration.users._confirm', ['id' => 'create'])
        <x-slot:actions>
            <a href="{{ route('admin.administration.users.index') }}" class="btn btn-light">Cancel</a>
            <button type="submit" class="btn btn-primary">Create account</button>
        </x-slot:actions>
    </x-admin.form-card>
</main>
</x-admin-layout>
