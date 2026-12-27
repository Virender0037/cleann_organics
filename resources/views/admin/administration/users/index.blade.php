<x-admin-layout title="Staff">
<main id="ap-main" class="pc-container-edit">

    <x-admin.breadcrumb :items="[['label' => 'Administration'], ['label' => 'Staff']]" />
    <x-admin.page-header title="Staff" subtitle="People who can sign in to this admin panel">
        <x-slot:actions>
            @adminroute('admin.administration.users.create')
                <a href="{{ route('admin.administration.users.create') }}" class="btn btn-primary"><i class="ph ph-plus me-1" aria-hidden="true"></i> Add staff member</a>
            @endadminroute
        </x-slot:actions>
    </x-admin.page-header>

    @include('admin.partials.alerts')

    <x-admin.table-card title="Staff accounts">
        <x-slot:toolbar>
            <x-admin.filter-toolbar action="{{ route('admin.administration.users.index') }}">
                <div class="col-md-4">
                    <input aria-label="Search name or email" type="search" name="search" class="form-control" value="{{ is_string(request('search')) ? request('search') : '' }}" placeholder="Search name or email" maxlength="100">
                </div>
                <div class="col-md-3">
                    <select name="role" class="form-select" aria-label="Role">
                        <option value="">All roles</option>
                        <option value="superadmin" @selected(request('role') === 'superadmin')>Super Admin</option>
                        @foreach ($roles as $id => $name)
                            <option value="{{ $id }}" @selected(request('role') === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="status" class="form-select" aria-label="Status">
                        <option value="">Any status</option>
                        <option value="active" @selected(request('status') === 'active')>Active</option>
                        <option value="inactive" @selected(request('status') === 'inactive')>Suspended</option>
                    </select>
                </div>
            </x-admin.filter-toolbar>
        </x-slot:toolbar>

        <x-slot:head>
            <th>Name</th>
            <th>Email</th>
            <th>Role</th>
            <th>Status</th>
            <th><span class="visually-hidden">Actions</span></th>
        </x-slot:head>

        @forelse ($users as $user)
            <tr>
                <td>{{ $user->name }}@if ($user->is(auth()->user())) <small class="text-muted">(you)</small>@endif</td>
                <td>{{ $user->email }}</td>
                <td>{{ $user->adminRoleName() }}</td>
                <td><x-admin.status-badge :status="$user->status" :label="$user->status === 'inactive' ? 'Suspended' : 'Active'" /></td>
                <td class="text-end">
                    @adminroute('admin.administration.users.show')
                        <a href="{{ route('admin.administration.users.show', $user) }}" class="btn btn-sm btn-light-secondary">View<span class="visually-hidden"> {{ $user->name }}</span></a>
                    @endadminroute
                </td>
            </tr>
        @empty
            <tr><td colspan="5"><x-admin.empty-state>No staff match these filters.</x-admin.empty-state></td></tr>
        @endforelse

        <x-slot:pagination>{{ $users->links() }}</x-slot:pagination>
    </x-admin.table-card>

</main>
</x-admin-layout>
