<x-admin-layout title="Permissions">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Administration'], ['label' => 'Permissions']]" />
    <x-admin.page-header title="Permissions" subtitle="Every permission and the roles that have it. Change it on the role." />

    <x-admin.table-card title="Role and permission matrix">
        <x-slot:head>
            <th scope="col">Permission</th>
            <th scope="col">Super Admin</th>
            @foreach ($roles as $role)<th scope="col">{{ $role->name }}</th>@endforeach
        </x-slot:head>
        @php($held = $roles->mapWithKeys(fn ($role) => [$role->id => array_flip($role->permissions->pluck('name')->all())]))
        @foreach (\App\Support\AdminAccess::MODULES as $module => [$label, $actions])
            <tr><th colspan="{{ $roles->count() + 2 }}" scope="colgroup">{{ $label }}</th></tr>
            @foreach ($actions as $action)
                <tr>
                    <th scope="row" class="fw-normal ps-4">{{ ucfirst($action) }}</th>
                    <td><i class="ph ph-check" aria-hidden="true"></i><span class="visually-hidden">Yes</span></td>
                    @foreach ($roles as $role)
                        <td>@if (isset($held[$role->id][$module.'.'.$action]))<i class="ph ph-check" aria-hidden="true"></i><span class="visually-hidden">Yes</span>@else<span aria-hidden="true">–</span><span class="visually-hidden">No</span>@endif</td>
                    @endforeach
                </tr>
            @endforeach
        @endforeach
    </x-admin.table-card>
</main>
</x-admin-layout>
