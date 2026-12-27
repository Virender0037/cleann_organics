<x-admin-layout title="Roles">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Administration'], ['label' => 'Roles']]" />
    <x-admin.page-header title="Roles" subtitle="What each kind of staff member may do">
        <x-slot:actions>
            @adminroute('admin.administration.roles.create')
                <a href="{{ route('admin.administration.roles.create') }}" class="btn btn-primary"><i class="ph ph-plus me-1" aria-hidden="true"></i> Add role</a>
            @endadminroute
        </x-slot:actions>
    </x-admin.page-header>
    @include('admin.partials.alerts')

    <x-admin.table-card title="Roles">
        <x-slot:head><th>Role</th><th>For</th><th>Permissions</th><th>Staff</th><th><span class="visually-hidden">Actions</span></th></x-slot:head>
        <tr>
            <td><strong>Super Admin</strong></td>
            <td>Full access, including staff, roles and credentials. Cannot be changed or limited.</td>
            <td>All</td>
            <td>{{ $superAdmins }}</td>
            <td></td>
        </tr>
        @foreach ($roles as $role)
            <tr>
                <td><strong>{{ $role->name }}</strong></td>
                <td>{{ $purposes[$role->name] ?? 'Added by this shop.' }}</td>
                <td>{{ $role->permissions_count }}</td>
                <td>{{ $role->users_count }}</td>
                <td class="text-end">
                    @adminroute('admin.administration.roles.edit')
                        <a href="{{ route('admin.administration.roles.edit', $role) }}" class="btn btn-sm btn-light-secondary">Edit<span class="visually-hidden"> {{ $role->name }}</span></a>
                    @endadminroute
                </td>
            </tr>
        @endforeach
    </x-admin.table-card>
</main>
</x-admin-layout>
