<?php

namespace App\Services\Auth\Google;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Socialite\Two\GoogleProvider as SocialiteGoogleProvider;
use Laravel\Socialite\Two\InvalidStateException;

/**
 * Socialite's Google provider (state, PKCE, code exchange), taking the customer's identity from the OpenID Connect
 * ID token instead of a second "userinfo" request. That adds a nonce and audience check and saves one call.
 *
 * The ID token arrives straight from Google's token endpoint over TLS, never through the browser, so TLS proves who
 * issued it and checking its signature as well is optional (OpenID Connect Core 3.1.3.7, rule 6). Never pass a
 * token from any other source to this class. Tokens are used here and dropped: never stored, logged or returned.
 */
class GoogleProvider extends SocialiteGoogleProvider
{
    private const ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];

    private const CLOCK_SKEW_SECONDS = 60;

    /** @throws GoogleSignInException|InvalidStateException */
    public function identity(string $nonce): GoogleIdentity
    {
        if ($this->hasInvalidState()) {
            throw new InvalidStateException;
        }

        $claims = $this->claims($this->getAccessTokenResponse($this->getCode()));

        $valid = in_array($claims['iss'] ?? null, self::ISSUERS, true)
            && ($claims['aud'] ?? null) === $this->clientId
            && ($claims['azp'] ?? $this->clientId) === $this->clientId
            && is_numeric($claims['exp'] ?? null) && (int) $claims['exp'] > now()->getTimestamp() - self::CLOCK_SKEW_SECONDS
            && is_string($claims['nonce'] ?? null) && hash_equals($nonce, $claims['nonce'])
            && is_string($claims['sub'] ?? null) && preg_match('/^[\x21-\x7E]{1,255}\z/', $claims['sub']) === 1;

        if (! $valid) {
            throw new GoogleSignInException('invalid_response', 'id_token_rejected');
        }

        $email = is_string($claims['email'] ?? null) ? Str::lower(trim($claims['email'])) : '';

        if ($email === '' || strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new GoogleSignInException('email_missing');
        }

        if (! in_array($claims['email_verified'] ?? false, [true, 'true'], true)) {
            throw new GoogleSignInException('email_unverified');
        }

        $name = is_string($claims['name'] ?? null) ? (string) preg_replace('/[\p{C}\s]+/u', ' ', $claims['name']) : '';
        $name = trim(mb_substr(trim($name), 0, 255));

        return new GoogleIdentity($claims['sub'], $email, $name !== '' ? $name : Str::before($email, '@'));
    }

    /** Socialite's exchange, with short timeouts and errors reduced to a safe reason (a code works once: no retry). */
    public function getAccessTokenResponse($code)
    {
        try {
            $response = Http::asForm()->acceptJson()->connectTimeout(5)->timeout(10)->withoutRedirecting()
                ->post($this->getTokenUrl(), $this->getTokenFields($code));
        } catch (ConnectionException) {
            throw new GoogleSignInException('unavailable', 'connection_failed');
        }

        if ($response->successful()) {
            return (array) $response->json();
        }

        if ($response->serverError() || $response->status() === 429) {
            throw new GoogleSignInException('unavailable', 'http_'.$response->status());
        }

        $error = $response->json('error');
        $error = is_string($error) && preg_match('/^[a-z_]{1,50}\z/', $error) ? $error : 'http_'.$response->status();

        throw new GoogleSignInException(match ($error) {
            'invalid_grant' => 'expired_code',
            'invalid_client', 'unauthorized_client', 'redirect_uri_mismatch' => 'misconfigured',
            default => 'invalid_response',
        }, $error);
    }

    // The endpoints in Google's OpenID discovery document (Socialite still uses the older aliases).
    protected function getAuthUrl($state)
    {
        return $this->buildAuthUrlFromBase('https://accounts.google.com/o/oauth2/v2/auth', $state);
    }

    protected function getTokenUrl()
    {
        return 'https://oauth2.googleapis.com/token';
    }

    private function claims(array $response): array
    {
        $parts = is_string($response['id_token'] ?? null) ? explode('.', $response['id_token']) : [];
        $payload = count($parts) === 3 ? base64_decode(strtr($parts[1], '-_', '+/'), true) : false;
        $claims = $payload === false ? null : json_decode($payload, true);

        if (! is_array($claims)) {
            throw new GoogleSignInException('invalid_response', 'id_token_missing');
        }

        return $claims;
    }
}
