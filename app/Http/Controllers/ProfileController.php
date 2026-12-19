<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Services\Customers\AccountDeletionService;
use App\Support\Auth\GoogleConfirmation;
use App\Support\Auth\GuardSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;

/**
 * Phase J: the profile *page* is now rendered by
 * Storefront\AccountController::settings() (the consolidated Shopery
 * account-settings page). This controller keeps only the update/destroy
 * actions.
 */
class ProfileController extends Controller
{
    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the customer's account. Orders and payments are kept (AccountDeletionService).
     */
    public function destroy(Request $request, AccountDeletionService $accounts): RedirectResponse
    {
        if ($request->user()->role === 'superadmin') {
            return back()->with('error', 'Administrator accounts cannot be deleted here.');
        }

        if ($request->user()->hasPassword()) {
            $request->validateWithBag('userDeletion', [
                'password' => ['required', 'current_password'],
            ]);
        } elseif (! GoogleConfirmation::isRecent($request)) {
            // Registered with Google and has no password to enter: a fresh Google confirmation takes its place.
            return back()->with('error', 'Please confirm it is you with Google before deleting your account.');
        }

        $accounts->delete($request->user());

        GuardSession::logout($request, GuardSession::WEB);

        return Redirect::to('/');
    }
}
