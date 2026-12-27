<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Admin\ActivityLogger;
use App\Services\Admin\Staff\StaffAccounts;
use App\Support\AdminAccess;
use App\Support\AdminRoles;
use App\Support\ConfirmsAdminPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/** Roles and the permission matrix. Super Admin is fixed: it is shown but cannot be edited. */
class RoleController extends Controller
{
    use ConfirmsAdminPassword;

    public function __construct(private StaffAccounts $staff, private ActivityLogger $log) {}

    public function index(): View
    {
        return view('admin.administration.roles.index', [
            'roles' => $this->roles()->withCount(['permissions', 'users'])->get(),
            'superAdmins' => User::where('role', 'superadmin')->count(),
            'purposes' => array_map(fn (array $role) => $role[0], AdminRoles::defaults()),
        ]);
    }

    public function permissions(): View
    {
        return view('admin.administration.permissions.index', ['roles' => $this->roles()->with('permissions')->get()]);
    }

    public function create(): View
    {
        return view('admin.administration.roles.create', ['granted' => [], 'role' => null, 'actor' => AdminAccess::user()]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$name, $permissions] = $this->input($request);

        DB::transaction(function () use ($name, $permissions) {
            $role = Role::create(['name' => $name, 'guard_name' => AdminAccess::GUARD]);
            $role->syncPermissions($permissions);
            $this->log->record('roles', 'created', $role, new: ['access' => implode(', ', $permissions)]);
        });

        return redirect()->route('admin.administration.roles.index')->with('success', 'Role created.');
    }

    public function edit(Role $role): View
    {
        $this->authorizeRole($role);

        return view('admin.administration.roles.edit', ['role' => $role, 'granted' => $role->permissions->pluck('name')->all(), 'actor' => AdminAccess::user()]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->authorizeRole($role);
        [$name, $permissions] = $this->input($request, $role);

        DB::transaction(function () use ($role, $name, $permissions) {
            $before = $role->permissions->pluck('name')->all();
            $oldName = $role->name;
            $role->update(['name' => $name]);
            $role->syncPermissions($permissions);
            $this->log->record('roles', 'updated', $role,
                old: ['name' => $oldName, 'removed' => array_values(array_diff($before, $permissions))],
                new: ['name' => $name, 'added' => array_values(array_diff($permissions, $before))]);
        });

        return redirect()->route('admin.administration.roles.index')->with('success', 'Role updated. It applies from the next page each person opens.');
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        $this->authorizeRole($role);
        $this->confirmAdminPassword($request);

        if ($role->users()->exists()) {
            return back()->with('error', 'This role is still given to staff. Give them another role first.');
        }

        DB::transaction(function () use ($role) {
            $this->log->record('roles', 'deleted', $role, old: ['access' => $role->permissions->pluck('name')->implode(', ')]);
            $role->delete();
        });

        return redirect()->route('admin.administration.roles.index')->with('success', 'Role deleted.');
    }

    private function roles()
    {
        return Role::where('guard_name', AdminAccess::GUARD)->orderBy('id');
    }

    private function authorizeRole(Role $role): void
    {
        $actor = AdminAccess::user();
        abort_unless($role->guard_name === AdminAccess::GUARD, 404);
        abort_if($actor->hasRole($role), 403, 'You cannot change your own role.');
        abort_unless($this->staff->holdsAll($actor, $role->permissions->pluck('name')->all()), 403, 'This role has access you do not have, so you cannot change it.');
    }

    /** @return array{0: string, 1: list<string>} */
    private function input(Request $request, ?Role $role = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('roles')->where('guard_name', AdminAccess::GUARD)->ignore($role), Rule::notIn([AdminRoles::SUPER_ADMIN, 'superadmin', 'super admin'])],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(AdminAccess::permissions())],
        ], ['name.not_in' => 'That name is reserved.']);
        $this->confirmAdminPassword($request);
        $permissions = array_values(array_unique($data['permissions'] ?? []));

        if (! $this->staff->holdsAll(AdminAccess::user(), $permissions)) {
            throw ValidationException::withMessages(['permissions' => 'You cannot give access you do not have yourself.']);
        }

        return [$data['name'], $permissions];
    }
}
