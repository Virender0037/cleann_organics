<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    // The storefront's sign-in and registration pages are the Shopery views at
    // /sign-in and /create-account. These Breeze GET routes are kept purely so
    // route('login') and route('register') still resolve — Laravel's own
    // internals and NewPasswordController's post-reset redirect rely on
    // route('login') — but they forward to the Shopery pages rather than
    // rendering the Breeze/Tailwind views. The POST endpoints below are
    // unchanged and remain the real handlers.
    Route::get('register', fn () => redirect()->route('create-account'))
        ->name('register');

    Route::post('register', [RegisteredUserController::class, 'store'])->middleware('throttle:register');

    Route::get('login', fn () => redirect()->route('sign-in'))
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:sign-in');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:password-email')
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:password-email')
        ->name('password.store');
});

// Customer Google Sign-In. The callback has no guest/auth middleware: the same registered URL also finishes
// "connect", "confirm" and the admin's configuration check; GoogleAuthController decides from the session.
Route::middleware('no-store')->prefix('auth/google')->name('google.')->controller(GoogleAuthController::class)->group(function () {
    Route::get('callback', 'callback')->middleware('throttle:google-sign-in')->name('callback');
    Route::get('test-access', 'testAccess')->middleware('signed:relative')->name('test-access');

    Route::middleware('guest')->group(function () {
        Route::get('redirect', 'redirect')->middleware('throttle:google-sign-in')->name('redirect');
        Route::get('link', 'showLink')->name('link');
        Route::post('link', 'link')->middleware('throttle:20,1')->name('link.store');
    });
});

Route::middleware('auth')->group(function () {
    Route::prefix('account/google')->name('account.google.')->controller(GoogleAuthController::class)->middleware('throttle:10,1')->group(function () {
        Route::post('connect', 'connect')->name('connect');
        Route::post('confirm', 'confirm')->name('confirm');
        Route::delete('/', 'disconnect')->name('disconnect');
    });

    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store'])->middleware('throttle:password-check');

    Route::put('password', [PasswordController::class, 'update'])->middleware('throttle:password-check')->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
