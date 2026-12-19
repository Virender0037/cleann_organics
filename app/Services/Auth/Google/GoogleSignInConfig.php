<?php

namespace App\Services\Auth\Google;

use App\Models\AuthProviderSetting;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The single place that decides whether and how Google Sign-In works. The button, the OAuth routes and the admin
 * screen all ask this class, so hiding the button and refusing the request can never disagree.
 *
 * Precedence (same rule as RazorpayConfig):
 *  1. A saved Admin → Settings → Authentication → Google Sign-In row is authoritative, including "disabled": the
 *     GOOGLE_* .env values are then ignored, so an explicit admin "off" can't be undone by environment defaults.
 *     Only GOOGLE_REDIRECT_URI always applies, because it describes the server, not the account.
 *  2. No saved row: GOOGLE_SIGN_IN_ENABLED (default false), GOOGLE_CLIENT_ID / _SECRET, GOOGLE_ALLOW_REGISTRATION.
 *
 * Read once per request, only by pages that offer Google Sign-In; not cached, so a save applies immediately.
 */
class GoogleSignInConfig
{
    public const PROVIDER = 'google';

    public const CLIENT_ID_PATTERN = '/^\d{6,30}-[a-z0-9]{10,64}\.apps\.googleusercontent\.com$/';

    /** Session flag set by the admin's signed test link: shows the button while access is limited to testers. */
    public const PREVIEW_KEY = 'google_sign_in_preview';

    private bool $loaded = false;

    private ?AuthProviderSetting $settings = null;

    public function settings(): ?AuthProviderSetting
    {
        if (! $this->loaded) {
            $this->loaded = true;
            try {
                $this->settings = AuthProviderSetting::query()->where('provider', self::PROVIDER)->first();
            } catch (QueryException) {
                $this->settings = null; // before the migration has run on a server
            }
        }

        return $this->settings;
    }

    /** Call after saving, so this request sees the new values. */
    public function refresh(): void
    {
        $this->loaded = false;
        $this->settings = null;
    }

    public function source(): string
    {
        return $this->settings() ? 'database' : 'environment';
    }

    public function isEnabled(): bool
    {
        $enabled = $this->settings() ? $this->settings()->enabled : (bool) config('services.google.enabled');

        return $enabled && $this->hasCredentials();
    }

    /** Enabled, and open to this visitor: everyone, or only browsers that opened the admin's test link. */
    public function isOfferedTo(Request $request): bool
    {
        return $this->isEnabled()
            && ($this->isOpenToEveryone() || ($request->hasSession() && $request->session()->get(self::PREVIEW_KEY) === true));
    }

    public function isOpenToEveryone(): bool
    {
        return ! $this->settings() || $this->settings()->access_mode === 'everyone';
    }

    /** Whether this verified Google email may use Google Sign-In now. */
    public function allowsEmail(string $email): bool
    {
        return $this->isOpenToEveryone() || in_array(Str::lower($email), $this->testerEmails(), true);
    }

    /** @return list<string> */
    public function testerEmails(): array
    {
        return array_values((array) ($this->settings()?->tester_emails ?? []));
    }

    public function allowsRegistration(): bool
    {
        return $this->settings() ? $this->settings()->allow_registration : (bool) config('services.google.allow_registration');
    }

    /** Active customers who registered with Google and never chose a password: without Google they need a reset email. */
    public function customersWithoutPassword(): int
    {
        return User::query()->where('role', 'customer')->where('status', 'active')->where('has_password', false)->count();
    }

    /** Google Sign-In was switched off in admin while some customers have no other way in: tell them how to get back. */
    public function needsRecoveryHint(): bool
    {
        return $this->settings() !== null && ! $this->isEnabled() && $this->customersWithoutPassword() > 0;
    }

    public function clientId(): string
    {
        return trim((string) ($this->settings() ? $this->settings()->client_id : config('services.google.client_id')));
    }

    public function clientSecret(): string
    {
        if (! $this->settings()) {
            return (string) config('services.google.client_secret');
        }

        try {
            return (string) $this->settings()->client_secret;
        } catch (DecryptException) {
            return ''; // APP_KEY changed since it was saved: treated as missing, so the admin is asked for it again
        }
    }

    public function hasCredentials(): bool
    {
        return $this->clientId() !== '' && $this->clientSecret() !== '';
    }

    public function hasValidClientIdFormat(): bool
    {
        return preg_match(self::CLIENT_ID_PATTERN, $this->clientId()) === 1;
    }

    /** The exact redirect URI to register in Google Cloud: GOOGLE_REDIRECT_URI, else the canonical host, else this host. */
    public function callbackUrl(): string
    {
        $configured = trim((string) config('services.google.redirect'));

        if ($configured !== '') {
            return $configured;
        }

        $host = config('app.canonical_host');

        return is_string($host) && $host !== ''
            ? 'https://'.$host.route('google.callback', absolute: false)
            : route('google.callback');
    }

    /** Why the callback URL can't work with Google on this site, or null when it looks right. */
    public function callbackUrlProblem(Request $request): ?string
    {
        $parts = parse_url($this->callbackUrl()) ?: [];
        $host = $parts['host'] ?? '';

        if (! in_array($host, ['localhost', '127.0.0.1'], true) && ($parts['scheme'] ?? '') !== 'https') {
            return 'Google requires https:// for this address.';
        }

        if (strcasecmp($host, $request->getHost()) !== 0) {
            return 'Its host ('.$host.') is not the one you are using now ('.$request->getHost().').';
        }

        if (($parts['path'] ?? '') !== parse_url(route('google.callback'), PHP_URL_PATH)) {
            return 'Its path must be '.parse_url(route('google.callback'), PHP_URL_PATH).'.';
        }

        return null;
    }

    /** 1234••••ab12.apps.googleusercontent.com: enough to recognise the client. */
    public static function maskClientId(?string $clientId): string
    {
        $clientId = (string) $clientId;

        if ($clientId === '') {
            return '';
        }

        $suffix = '.apps.googleusercontent.com';
        $name = Str::before($clientId, $suffix);

        return substr($name, 0, 4).'••••'.substr($name, -4).(str_ends_with($clientId, $suffix) ? $suffix : '');
    }
}
