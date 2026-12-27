<?php

namespace App\Services\Auth\Google;

use App\Models\AuthProviderAudit;
use App\Support\Auth\GuardSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The admin's "Verify configuration": a real Google sign-in with the saved credentials and callback URL, which is
 * the only thing that proves they work. It records the result and nothing else: no account is created, linked or
 * signed in, and the admin session and its clock are not touched.
 */
class GoogleVerification
{
    public function __construct(
        private readonly GoogleSignInConfig $config,
        private readonly GoogleOAuthFlow $flow,
    ) {}

    public function start(Request $request): RedirectResponse
    {
        return $this->flow->start($request, GoogleOAuthFlow::VERIFY, (int) Auth::guard(GuardSession::ADMIN)->id());
    }

    public function complete(Request $request, array $flow): RedirectResponse
    {
        $admin = Auth::guard(GuardSession::ADMIN)->user();

        if (! $admin || (int) $admin->id !== $flow['user_id'] || ! $admin->canAdmin('integrations.manage')) {
            return redirect()->route('admin.login')->with('error', 'Please sign in to the admin panel and verify Google Sign-In again.');
        }

        $page = redirect()->route('admin.settings.authentication.google');
        $revision = $this->config->settings()?->revision;

        try {
            $this->flow->identity($request, $flow);
        } catch (GoogleSignInException $e) {
            if ($e->reason === 'cancelled') {
                return $page->with('warning', 'Verification was cancelled at Google. Nothing changed.');
            }

            $message = $this->explain($e);
            $this->record($request, $revision, 'failed', $message);

            return $page->with('error', 'Verification failed. '.$message);
        }

        $this->record($request, $revision, 'verified', 'A real Google sign-in succeeded with these credentials and this callback URL.');

        return $page->with('success', 'Verified: a real Google sign-in succeeded with the saved credentials and callback URL.');
    }

    private function record(Request $request, ?int $revision, string $status, string $message): void
    {
        $this->config->refresh();
        $settings = $this->config->settings();

        // Saved by someone else while Google was open: this result says nothing about the new values.
        if (! $settings || $settings->revision !== $revision) {
            return;
        }

        $settings->timestamps = false; // "Last updated" means the configuration, not this check
        $settings->forceFill([
            'verification_status' => $status,
            'verification_message' => $message,
            'last_verified_at' => now(),
        ])->save();
        $settings->timestamps = true; // off, Eloquent also reads updated_at as plain text

        AuthProviderAudit::create([
            'provider' => GoogleSignInConfig::PROVIDER,
            'user_id' => Auth::guard(GuardSession::ADMIN)->id(),
            'action' => 'configuration_'.$status,
            'details' => [],
            'ip_address' => $request->ip(),
        ]);
    }

    private function explain(GoogleSignInException $e): string
    {
        return match ($e->providerError) {
            'invalid_client', 'unauthorized_client' => 'Google rejected the Client ID or Client Secret. Replace the Client Secret and try again.',
            'redirect_uri_mismatch' => 'The callback URL is not registered for this client in Google Cloud.',
            'invalid_grant' => 'The sign-in took too long or was already used. Please try again.',
            'connection_failed' => 'This server could not reach Google (timeout or network problem).',
            'missing_credentials' => 'Save the Client ID and Client Secret first.',
            default => match ($e->reason) {
                'unavailable' => 'Google is temporarily unavailable. Please try again later.',
                'email_missing', 'email_unverified' => 'Google accepted the credentials, but that Google account has no verified email address. Try another account.',
                default => 'Google\'s answer could not be confirmed. Check the Client ID and try again.',
            },
        };
    }
}
