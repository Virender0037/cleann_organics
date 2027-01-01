<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Admin\Staff\StaffAccounts;
use App\Services\Notifications\AccountNotices;
use App\Support\AdminAccess;
use App\Support\ConfirmsAdminPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/** Staff accounts. Every rule about who may change whom lives in StaffAccounts; customers never appear here. */
class UserController extends Controller
{
    use ConfirmsAdminPassword;

    public function __construct(private StaffAccounts $staff) {}

    public function index(Request $request): View
    {
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $role = is_string($request->query('role')) ? $request->query('role') : '';

        $users = User::whereIn('role', ['superadmin', 'staff'])
            ->with('roles.permissions')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($role === 'superadmin', fn ($query) => $query->where('role', 'superadmin'))
            ->when(ctype_digit($role), fn ($query) => $query->whereHas('roles', fn ($roles) => $roles->whereKey((int) $role)))
            ->when(in_array($request->query('status'), ['active', 'inactive'], true), fn ($query) => $query->where('status', $request->query('status')))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.administration.users.index', [
            'users' => $users,
            'roles' => Role::where('guard_name', AdminAccess::GUARD)->orderBy('name')->pluck('name', 'id'),
            'staff' => $this->staff,
        ]);
    }

    public function show(User $user): View
    {
        abort_unless($user->isStaff(), 404);

        return view('admin.administration.users.show', [
            'user' => $user->load('roles.permissions'),
            'canManage' => $this->staff->canManage(AdminAccess::user(), $user),
            'activity' => AdminAccess::allows('activity_logs.view')
                ? ActivityLog::where('user_id', $user->id)->latest('id')->limit(20)->get()
                : null,
        ]);
    }

    public function create(): View
    {
        return view('admin.administration.users.create', ['roles' => $this->staff->assignableRoles(AdminAccess::user())]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules() + ['password' => ['required', 'confirmed', Password::defaults()]], $this->messages());
        $this->confirmAdminPassword($request);

        $user = $this->staff->create(AdminAccess::user(), $data);

        return redirect()->route('admin.administration.users.show', $user)->with('success', 'Staff account created. Give the person their password in private and ask them to change it under My profile.');
    }

    public function edit(User $user): View
    {
        abort_unless($user->isStaff(), 404);
        abort_unless($this->staff->canManage(AdminAccess::user(), $user), 403, 'You cannot change this account.');

        return view('admin.administration.users.edit', ['user' => $user, 'roles' => $this->staff->assignableRoles(AdminAccess::user())]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);
        $data = $request->validate($this->rules($user), $this->messages());
        $this->confirmAdminPassword($request);
        $this->staff->update(AdminAccess::user(), $user, $data);

        return redirect()->route('admin.administration.users.show', $user)->with('success', 'Staff account updated.');
    }

    public function password(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);
        $data = $request->validate(['password' => ['required', 'confirmed', Password::defaults()]]);
        $this->confirmAdminPassword($request);
        $this->staff->setPassword(AdminAccess::user(), $user, $data['password']);
        app(AccountNotices::class)->passwordChanged($user);

        return redirect()->route('admin.administration.users.show', $user)->with('success', 'Password changed. Every open session of this account has ended.');
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);
        $this->confirmAdminPassword($request);
        $this->staff->suspend(AdminAccess::user(), $user);

        return back()->with('success', $user->name.' is suspended and signed out.');
    }

    public function activate(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isStaff(), 404);
        $this->confirmAdminPassword($request);
        $this->staff->activate(AdminAccess::user(), $user);

        return back()->with('success', $user->name.' can sign in again.');
    }

    private function rules(?User $user = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]*$/'],
            'role' => ['required', 'string', 'max:20'],
        ];
    }

    private function messages(): array
    {
        return ['email.unique' => 'An account with this email already exists. Staff need their own address, separate from a customer account.'];
    }
}
