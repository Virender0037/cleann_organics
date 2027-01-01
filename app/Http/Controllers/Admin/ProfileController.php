<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateAdminPasswordRequest;
use App\Http\Requests\Admin\UpdateAdminProfileRequest;
use App\Services\Notifications\AccountNotices;
use App\Support\ImageSizes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * A logged-in admin's own profile — deliberately has no {user} route
 * parameter anywhere. Every action here operates on $request->user() only,
 * so there is no way to target another account's profile, avatar, or
 * password through this controller regardless of what a request contains.
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('admin.profile.edit', ['user' => $request->user()]);
    }

    public function update(UpdateAdminProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->safe()->except('avatar');

        if ($request->hasFile('avatar')) {
            if ($user->avatar) {
                ImageSizes::delete($user->avatar);
            }

            $data['avatar'] = ImageSizes::store($request->file('avatar'), 'avatars');
        }

        $user->update($data);

        return back()->with('success', 'Profile updated.');
    }

    /** The colour scheme of this person's admin panel, on every device they sign in on. */
    public function updateTheme(Request $request): JsonResponse|RedirectResponse
    {
        $theme = $request->validate(['theme' => ['required', 'in:light,dark,system']])['theme'];
        $request->user()->forceFill(['admin_theme' => $theme])->saveQuietly();

        return $request->expectsJson() ? response()->json(['theme' => $theme]) : back();
    }

    public function updatePassword(UpdateAdminPasswordRequest $request): RedirectResponse
    {
        $request->user()->update([
            'password' => Hash::make($request->validated('password')),
        ]);

        app(AccountNotices::class)->passwordChanged($request->user());

        return back()->with('success', 'Password updated.');
    }

    public function destroyAvatar(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->avatar) {
            ImageSizes::delete($user->avatar);
            $user->update(['avatar' => null]);
        }

        return back()->with('success', 'Profile image removed.');
    }
}
