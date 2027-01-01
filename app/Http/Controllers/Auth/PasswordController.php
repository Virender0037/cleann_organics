<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Notifications\AccountNotices;
use App\Support\Auth\GoogleConfirmation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        // Registered with Google and has no password to enter: a fresh Google confirmation takes its place.
        $setsFirstPassword = ! $request->user()->hasPassword();

        if ($setsFirstPassword && ! GoogleConfirmation::isRecent($request)) {
            return back()->with('error', 'Please confirm it is you with Google before setting a password.');
        }

        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => $setsFirstPassword ? ['prohibited'] : ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        app(AccountNotices::class)->passwordChanged($request->user());
        GoogleConfirmation::forget($request);

        return back()->with('status', 'password-updated');
    }
}
