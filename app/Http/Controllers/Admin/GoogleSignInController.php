<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuthProviderAudit;
use App\Models\AuthProviderSetting;
use App\Services\Auth\Google\GoogleSignInConfig;
use App\Services\Auth\Google\GoogleSignInException;
use App\Services\Auth\Google\GoogleVerification;
use App\Support\MailDelivery;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admin → Settings → Authentication → Google Sign-In. Works like PaymentGatewayController: one form saves the
 * credentials, every switch is its own action, the secret is write-only and encrypted, and every change is audited
 * without secret values. Changing credentials, switching on and opening to everyone need the admin's password.
 *
 * Access starts as "testers only": the button then shows only in browsers that opened the signed test link, and
 * only listed email addresses can finish. Opening to everyone needs a verified configuration. New credentials are
 * unverified, so they return an open site to testers only. The whole admin route group is superadmin-only.
 */
class GoogleSignInController extends Controller
{
    private const MAX_TESTERS = 50;

    public function __construct(private readonly GoogleSignInConfig $config) {}

    public function show(Request $request): View
    {
        return view('admin.settings.authentication.google', [
            'settings' => $this->config->settings(),
            'source' => $this->config->source(),
            'enabled' => $this->config->isEnabled(),
            'allowRegistration' => $this->config->allowsRegistration(),
            'openToEveryone' => $this->config->isOpenToEveryone(),
            'testerEmails' => $this->config->testerEmails(),
            'maskedClientId' => GoogleSignInConfig::maskClientId($this->config->clientId()),
            'secretSet' => $this->config->clientSecret() !== '',
            'hasCredentials' => $this->config->hasCredentials(),
            'clientIdValid' => $this->config->hasValidClientIdFormat(),
            'callbackUrl' => $this->config->callbackUrl(),
            'callbackProblem' => $this->config->callbackUrlProblem($request),
            'testAccessUrl' => url(URL::temporarySignedRoute('google.test-access', now()->addDays(7), absolute: false)),
            'googleOnlyCustomers' => $this->config->settings() ? $this->config->customersWithoutPassword() : 0,
            'mailProblem' => MailDelivery::problem(),
            'audits' => $this->config->settings()
                ? AuthProviderAudit::query()->with('user:id,name')->where('provider', GoogleSignInConfig::PROVIDER)->latest('id')->limit(15)->get()
                : collect(),
        ]);
    }

    /** Saves credentials and the tester list. Blank credential fields keep the saved values. */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'client_id' => ['nullable', 'string', 'regex:'.GoogleSignInConfig::CLIENT_ID_PATTERN],
            'client_secret' => ['nullable', 'string', 'min:10', 'max:255', 'regex:/^\S+$/'],
            'tester_emails' => ['nullable', 'string', 'max:5000'],
        ], [
            'client_id.regex' => 'A Google Client ID looks like 1234567890-abc123.apps.googleusercontent.com.',
            'client_secret.regex' => 'The Client Secret cannot contain spaces.',
        ]);

        $testers = $this->parseTesters((string) ($data['tester_emails'] ?? ''));

        return $this->mutate($request, (int) $data['revision'], function (AuthProviderSetting $settings) use ($request, $data, $testers) {
            $changes = [];
            $clientId = (string) ($data['client_id'] ?? '');
            $secret = (string) ($data['client_secret'] ?? '');
            $idChanged = $clientId !== '' && $clientId !== (string) $settings->client_id;

            if ($idChanged && $secret === '' && filled($settings->client_id)) {
                throw ValidationException::withMessages(['client_secret' => 'A different Client ID needs its own Client Secret. Enter both.']);
            }

            if ($idChanged) {
                $changes['client_id'] = (GoogleSignInConfig::maskClientId($settings->client_id) ?: 'none').' → '.GoogleSignInConfig::maskClientId($clientId);
                $settings->client_id = $clientId;
            }

            if ($secret !== '' && $secret !== $this->savedSecret($settings)) {
                $changes['client_secret'] = 'replaced';
                $settings->client_secret = $secret;
            }

            if ($changes !== []) {
                $this->requirePassword($request);
                $settings->forceFill(['verification_status' => null, 'verification_message' => null, 'last_verified_at' => null]);

                if ($settings->access_mode === 'everyone') {
                    $settings->access_mode = 'testers';
                    $changes['access'] = 'back to testers only until verified';
                }
            }

            if ($testers !== array_values((array) $settings->tester_emails)) {
                $settings->tester_emails = $testers;
                $changes['testers'] = count($testers).' listed';
            }

            if ($changes === [] && $settings->exists) {
                throw ValidationException::withMessages(['revision' => 'Nothing to save: no new values were entered.']);
            }

            return ['configuration_saved', $changes ?: ['source' => 'copied from .env'],
                isset($changes['access'])
                    ? 'Configuration saved. Google Sign-In is limited to testers until you verify the new credentials and open it again.'
                    : 'Configuration saved.'.(isset($changes['client_id']) || isset($changes['client_secret']) ? ' Use "Verify configuration" to test it with a real Google sign-in.' : '')];
        });
    }

    public function enable(Request $request): RedirectResponse
    {
        return $this->mutate($request, $this->revision($request), function (AuthProviderSetting $settings) use ($request) {
            if (blank($settings->client_id) || $this->savedSecret($settings) === '') {
                throw ValidationException::withMessages(['revision' => 'Save the Google Client ID and Client Secret before switching Google Sign-In on.']);
            }

            $this->requirePassword($request);
            $settings->enabled = true;

            return ['enabled', ['access' => $settings->access_mode], $settings->access_mode === 'everyone'
                ? 'Google Sign-In is ON for all customers.'
                : 'Google Sign-In is ON for testers only. Customers do not see it yet.'];
        });
    }

    public function disable(Request $request): RedirectResponse
    {
        return $this->mutate($request, $this->revision($request), function (AuthProviderSetting $settings) use ($request) {
            $this->requireLockoutConfirmation($request);
            $settings->enabled = false;

            return ['disabled', [], 'Google Sign-In is OFF. The button is hidden and Google sign-ins are refused.'];
        });
    }

    public function registration(Request $request): RedirectResponse
    {
        $allow = $request->validate(['allow' => ['required', 'boolean']])['allow'];

        return $this->mutate($request, $this->revision($request), function (AuthProviderSetting $settings) use ($allow) {
            $settings->allow_registration = (bool) $allow;

            return [$allow ? 'registration_enabled' : 'registration_disabled', [], $allow
                ? 'New customers can now create an account with Google.'
                : 'New accounts can no longer be created with Google. Customers already connected can still sign in.'];
        });
    }

    /** Testers only ↔ everyone. */
    public function access(Request $request): RedirectResponse
    {
        $mode = $request->validate(['mode' => ['required', 'in:testers,everyone']])['mode'];

        return $this->mutate($request, $this->revision($request), function (AuthProviderSetting $settings) use ($request, $mode) {
            if ($mode === 'everyone') {
                if ($settings->verification_status !== 'verified') {
                    throw ValidationException::withMessages(['revision' => 'Verify the configuration with a real Google sign-in before opening it to everyone.']);
                }

                $this->requirePassword($request);
            } else {
                $this->requireLockoutConfirmation($request);
            }

            $settings->access_mode = $mode;

            return ['access_changed', ['to' => $mode], $mode === 'everyone'
                ? 'Google Sign-In is open to all customers'.($settings->enabled ? '.' : ' once it is switched on.')
                : 'Google Sign-In is limited to testers.'];
        });
    }

    /** Sends the admin to Google; GoogleVerification records the result when they come back. */
    public function verify(Request $request, GoogleVerification $verification): RedirectResponse
    {
        if (! $this->config->settings()) {
            return $this->back()->with('error', 'Save the configuration on this page first, then verify it.');
        }

        try {
            return $verification->start($request);
        } catch (GoogleSignInException) {
            return $this->back()->with('error', 'Save the Client ID and Client Secret first.');
        }
    }

    /**
     * Applies one change under a row lock, after checking nobody else saved in the meantime (revision), and writes
     * the audit row in the same transaction. $change returns [action, details, success message].
     */
    private function mutate(Request $request, int $revision, \Closure $change): RedirectResponse
    {
        $message = DB::transaction(function () use ($request, $revision, $change) {
            $settings = AuthProviderSetting::query()->where('provider', GoogleSignInConfig::PROVIDER)->lockForUpdate()->first()
                ?? $this->newSettingsFromEnvironment();

            // A secret encrypted with an old APP_KEY can't be compared while saving: treat it as not set.
            if ($this->savedSecret($settings) === '') {
                $settings->setRawAttributes(['client_secret' => null] + $settings->getAttributes(), $settings->exists);
            }

            if ($settings->revision !== $revision) {
                throw ValidationException::withMessages(['revision' => 'Another admin changed these settings a moment ago. The page has been reloaded with the current values; please check and try again.']);
            }

            [$action, $details, $message] = $change($settings);

            $settings->revision++;
            $settings->updated_by = $request->user()->id;
            $settings->save();

            AuthProviderAudit::create([
                'provider' => GoogleSignInConfig::PROVIDER,
                'user_id' => $request->user()->id,
                'action' => $action,
                'details' => $details,
                'ip_address' => $request->ip(),
            ]);

            return $message;
        });

        $this->config->refresh();

        return $this->back()->with('success', $message);
    }

    /** The first save takes over from .env, keeping its credentials, on/off state and reach. */
    private function newSettingsFromEnvironment(): AuthProviderSetting
    {
        return new AuthProviderSetting([
            'provider' => GoogleSignInConfig::PROVIDER,
            'enabled' => $this->config->isEnabled(),
            'allow_registration' => $this->config->allowsRegistration(),
            'access_mode' => $this->config->isEnabled() ? 'everyone' : 'testers',
            'client_id' => $this->config->clientId() ?: null,
            'client_secret' => $this->config->clientSecret() ?: null,
        ]);
    }

    /** '' when none is saved or it can't be read any more (APP_KEY changed). */
    private function savedSecret(AuthProviderSetting $settings): string
    {
        try {
            return (string) $settings->client_secret;
        } catch (DecryptException) {
            return '';
        }
    }

    /** @return list<string> */
    private function parseTesters(string $input): array
    {
        $emails = array_values(array_unique(preg_split('/[\s,;]+/', Str::lower($input), -1, PREG_SPLIT_NO_EMPTY)));

        foreach ($emails as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw ValidationException::withMessages(['tester_emails' => 'One of the tester entries is not a valid email address. Put one address on each line.']);
            }
        }

        if (count($emails) > self::MAX_TESTERS) {
            throw ValidationException::withMessages(['tester_emails' => 'Enter at most '.self::MAX_TESTERS.' testers.']);
        }

        return $emails;
    }

    /** Customers without a password can only get back in by a password-reset email: the admin must accept that. */
    private function requireLockoutConfirmation(Request $request): void
    {
        $affected = $this->config->customersWithoutPassword();

        if ($affected > 0 && ! $request->boolean('confirm_lockout')) {
            throw ValidationException::withMessages(['confirm_lockout' => 'Tick the box to confirm: '.$affected.' '.Str::plural('customer', $affected).' without a password will need a password-reset email to sign in.']);
        }
    }

    private function revision(Request $request): int
    {
        return (int) $request->validate(['revision' => ['required', 'integer', 'min:0']])['revision'];
    }

    /** Recent re-authentication: the admin's own current password, on this very request. */
    private function requirePassword(Request $request): void
    {
        $request->validate(
            ['current_password' => ['required', 'string', 'current_password:admin']],
            ['current_password.required' => 'Enter your admin password to make this change.',
                'current_password.current_password' => 'That password is not correct.'],
        );
    }

    private function back(): RedirectResponse
    {
        return redirect()->route('admin.settings.authentication.google');
    }
}
