<x-admin-layout :title="$user->name">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Administration'], ['label' => 'Staff', 'url' => route('admin.administration.users.index')], ['label' => $user->name]]" />
    <x-admin.page-header title="{{ $user->name }}" subtitle="{{ $user->adminRoleName() }}">
        <x-slot:actions>
            @if ($canManage)
                @adminroute('admin.administration.users.edit')
                    <a href="{{ route('admin.administration.users.edit', $user) }}" class="btn btn-primary">Edit</a>
                @endadminroute
            @endif
        </x-slot:actions>
    </x-admin.page-header>
    @include('admin.partials.alerts')
    @error('staff') <div class="alert alert-danger" role="alert">{{ $message }}</div> @enderror

    <div class="row">
        <div class="col-lg-6">
            <section class="card"><div class="card-body">
                <h2 class="h5">Account</h2>
                <dl class="mb-0">
                    <dt>Email</dt><dd>{{ $user->email }}</dd>
                    <dt>Phone</dt><dd>{{ $user->phone ?: 'Not recorded' }}</dd>
                    <dt>Status</dt><dd><x-admin.status-badge :status="$user->status" :label="$user->status === 'inactive' ? 'Suspended' : 'Active'" /></dd>
                    <dt>Added</dt><dd>{{ $user->created_at?->inStoreTime()->format('d M Y, g:i A') }}</dd>
                </dl>
            </div></section>
            <section class="card"><div class="card-body">
                <h2 class="h5">Access</h2>
                @if ($user->isSuperAdmin())
                    <p class="mb-0">Super Admins can use everything in this panel.</p>
                @else
                    <ul class="mb-0">
                        @forelse ($user->getAllPermissions()->pluck('name')->groupBy(fn ($name) => strtok($name, '.')) as $module => $names)
                            <li>{{ \App\Support\AdminAccess::MODULES[$module][0] ?? $module }}: {{ $names->map(fn ($name) => \Illuminate\Support\Str::after($name, '.'))->implode(', ') }}</li>
                        @empty
                            <li>No access. Give this account a role.</li>
                        @endforelse
                    </ul>
                @endif
            </div></section>
        </div>

        @if ($canManage)
        <div class="col-lg-6">
            @adminroute('admin.administration.users.suspend')
            <x-admin.form-card :title="$user->status === 'inactive' ? 'Allow sign-in again' : 'Suspend this account'" :action="route($user->status === 'inactive' ? 'admin.administration.users.activate' : 'admin.administration.users.suspend', $user)">
                <p>{{ $user->status === 'inactive' ? 'The person can sign in again with their role.' : 'The person is signed out at once and cannot sign in until you allow it again.' }}</p>
                @include('admin.administration.users._confirm', ['id' => 'status'])
                <x-slot:actions><button type="submit" class="btn {{ $user->status === 'inactive' ? 'btn-primary' : 'btn-danger' }}">{{ $user->status === 'inactive' ? 'Allow sign-in' : 'Suspend' }}</button></x-slot:actions>
            </x-admin.form-card>
            @endadminroute
            @adminroute('admin.administration.users.password')
            <x-admin.form-card title="Set a new password" :action="route('admin.administration.users.password', $user)" method="PUT">
                @include('admin.administration.users._password')
                @include('admin.administration.users._confirm', ['id' => 'password'])
                <x-slot:actions><button type="submit" class="btn btn-primary">Set password</button></x-slot:actions>
            </x-admin.form-card>
            @endadminroute
        </div>
        @endif
    </div>

    @if ($activity !== null)
        <section class="card"><div class="card-body"><h2 class="h5">Recent activity</h2>@include('admin.administration.activity-logs._table', ['logs' => $activity])</div></section>
    @endif
</main>
</x-admin-layout>
