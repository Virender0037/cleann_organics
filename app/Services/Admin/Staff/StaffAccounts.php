<?php

namespace App\Services\Admin\Staff;

use App\Models\User;
use App\Services\Admin\ActivityLogger;
use App\Support\AdminAccess;
use App\Support\AdminRoles;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Every change to a staff account. Rules, enforced here rather than in the screens:
 *  - nobody changes their own role or status;
 *  - only a Super Admin touches a Super Admin or makes one;
 *  - nobody gives or manages access they do not hold themselves;
 *  - at least one active Super Admin always remains, also when two admins act at the same moment.
 * A suspended or demoted account loses the panel on its next request (EnsureAdminAccess).
 */
class StaffAccounts
{
    public function __construct(private ActivityLogger $log) {}

    /** Roles this person may hand out. Super Admin is the text 'superadmin', the others are role ids. */
    public function assignableRoles(User $actor): array
    {
        $roles = Role::where('guard_name', AdminAccess::GUARD)->with('permissions')->orderBy('name')->get()
            ->filter(fn (Role $role) => $this->holdsAll($actor, $role->permissions->pluck('name')->all()))
            ->mapWithKeys(fn (Role $role) => [(string) $role->id => $role->name])->all();

        return ($actor->isSuperAdmin() ? ['superadmin' => AdminRoles::SUPER_ADMIN] : []) + $roles;
    }

    public function canManage(User $actor, User $target): bool
    {
        if (! $target->isStaff() || $actor->is($target)) {
            return false;
        }

        return $actor->isSuperAdmin()
            || (! $target->isSuperAdmin() && $this->holdsAll($actor, $target->getAllPermissions()->pluck('name')->all()));
    }

    public function create(User $actor, array $data): User
    {
        $this->checkRole($actor, $data['role']);

        return DB::transaction(function () use ($actor, $data) {
            $user = new User(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'password' => $data['password']]);
            $user->role = $data['role'] === 'superadmin' ? 'superadmin' : 'staff';
            $user->status = 'active';
            $user->email_verified_at = now(); // set up by an admin who vouches for the address
            $user->save();
            $this->applyRole($user, $data['role']);
            $this->log->record('staff', 'role_assigned', $user, new: ['access' => $user->adminRoleName()], actor: $actor);

            return $user;
        });
    }

    public function update(User $actor, User $target, array $data): void
    {
        $this->change($actor, $target, function (User $user) use ($actor, $data) {
            $before = $user->adminRoleName();
            $user->fill(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null]);

            $current = $user->isSuperAdmin() ? 'superadmin' : (string) ($user->roles->first()?->id ?? '');

            if ($data['role'] !== $current) {
                $this->checkRole($actor, $data['role']);

                if ($user->isSuperAdmin()) {
                    $this->keepOneSuperAdmin($user);
                }

                $user->role = $data['role'] === 'superadmin' ? 'superadmin' : 'staff';
            }

            $user->save();

            if ($data['role'] !== $current) {
                $this->applyRole($user, $data['role']);
                $this->log->record('staff', 'role_changed', $user, old: ['access' => $before], new: ['access' => $user->adminRoleName()], actor: $actor);
            }
        });
    }

    public function suspend(User $actor, User $target): void
    {
        $this->change($actor, $target, function (User $user) use ($actor) {
            if ($user->isSuperAdmin()) {
                $this->keepOneSuperAdmin($user);
            }

            $user->status = 'inactive';
            $user->setRememberToken(Str::random(60));
            $user->save();
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            $this->log->record('staff', 'suspended', $user, actor: $actor);
        });
    }

    public function activate(User $actor, User $target): void
    {
        $this->change($actor, $target, function (User $user) use ($actor) {
            $user->status = 'active';
            $user->save();
            $this->log->record('staff', 'activated', $user, actor: $actor);
        });
    }

    /** The new password ends every open session of that account (AuthenticateSession compares the hash). */
    public function setPassword(User $actor, User $target, string $password): void
    {
        $this->change($actor, $target, function (User $user) use ($actor, $password) {
            $user->password = $password;
            $user->setRememberToken(Str::random(60));
            $user->save();
            $this->log->record('staff', 'password_set', $user, actor: $actor);
        });
    }

    public function holdsAll(User $actor, array $permissions): bool
    {
        return $actor->isSuperAdmin() || collect($permissions)->every(fn (string $permission) => $actor->canAdmin($permission));
    }

    /** Locks every Super Admin row first, always in the same order, so two simultaneous changes run one after the other. */
    private function change(User $actor, User $target, Closure $work): void
    {
        DB::transaction(function () use ($actor, $target, $work) {
            User::where('role', 'superadmin')->orWhere('id', $target->id)->orderBy('id')->lockForUpdate()->get(['id']);
            $user = User::findOrFail($target->id);

            // The person acting may have been suspended or demoted while waiting for the lock.
            if (! $this->canManage(User::findOrFail($actor->id), $user) || User::whereKey($actor->id)->value('status') === 'inactive') {
                throw ValidationException::withMessages(['staff' => $actor->is($user)
                    ? 'You cannot change your own role, status or password here. Use My profile, or ask another Super Admin.'
                    : 'You cannot change this account.']);
            }

            $work($user);
        });

        $target->refresh();
    }

    private function keepOneSuperAdmin(User $leaving): void
    {
        if (User::where('role', 'superadmin')->where('status', '!=', 'inactive')->whereKeyNot($leaving->id)->doesntExist()) {
            throw ValidationException::withMessages(['staff' => 'This is the last active Super Admin. Make someone else a Super Admin first.']);
        }
    }

    private function checkRole(User $actor, string $role): void
    {
        if (! array_key_exists($role, $this->assignableRoles($actor))) {
            throw ValidationException::withMessages(['role' => 'You cannot give this role.']);
        }
    }

    private function applyRole(User $user, string $role): void
    {
        $user->syncRoles($role === 'superadmin' ? [] : [Role::findById((int) $role, AdminAccess::GUARD)]);
        $user->load('roles');
    }
}
