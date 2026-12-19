<?php

namespace App\Services\Auth\Google;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

/**
 * One trip to Google and back. Socialite remembers a single `state` per session, so a second tab would break the
 * first; here each trip keeps its own state, PKCE verifier, nonce and purpose, and can be used once.
 */
class GoogleOAuthFlow
{
    /** Sign in or register. */
    public const LOGIN = 'login';

    /** Connect Google to the signed-in customer's account (password already confirmed). */
    public const CONNECT = 'connect';

    /** A customer without a password proves it is them before a sensitive change. */
    public const CONFIRM = 'confirm';

    /** An admin checks the saved configuration with a real Google sign-in. Signs nobody in. */
    public const VERIFY = 'verify';

    private const SESSION_KEY = 'google_oauth_flows';

    private const TTL_SECONDS = 600;

    private const MAX_OPEN = 5;

    public function __construct(private readonly GoogleSignInConfig $config) {}

    public function start(Request $request, string $purpose, ?int $userId = null): RedirectResponse
    {
        $nonce = Str::random(40);
        $response = $this->provider($request)->with(['nonce' => $nonce, 'prompt' => 'select_account'])->redirect();
        $session = $request->session();

        $flows = $this->openFlows($request);
        $flows[$session->pull('state')] = [
            'verifier' => $session->pull('code_verifier'),
            'nonce' => $nonce,
            'purpose' => $purpose,
            'user_id' => $userId,
            'started_at' => now()->getTimestamp(),
        ];
        $session->put(self::SESSION_KEY, array_slice($flows, -self::MAX_OPEN, null, true));

        // A plain Laravel redirect: Socialite's own class is Symfony's, which some middleware can't flash to.
        return redirect()->away($response->getTargetUrl());
    }

    /**
     * Takes the trip this callback belongs to out of the session, so it can never be used again.
     *
     * @return array{state: string, verifier: string, nonce: string, purpose: string, user_id: ?int, started_at: int}
     */
    public function claim(Request $request): array
    {
        $state = $request->query('state');
        $flows = $this->openFlows($request);

        if (! is_string($state) || ! isset($flows[$state])) {
            throw new GoogleSignInException('invalid_state');
        }

        $flow = $flows[$state];
        unset($flows[$state]);
        $request->session()->put(self::SESSION_KEY, $flows);

        return $flow + ['state' => $state];
    }

    /** Exchanges the authorization code and returns the verified Google account. */
    public function identity(Request $request, array $flow): GoogleIdentity
    {
        $error = $request->query('error');

        if ($error !== null) {
            $error = is_string($error) && preg_match('/^[a-z_]{1,50}\z/', $error) ? $error : 'unknown';

            throw new GoogleSignInException($error === 'access_denied' ? 'cancelled' : 'denied', $error);
        }

        if (! is_string($request->query('code')) || $request->query('code') === '') {
            throw new GoogleSignInException('missing_code');
        }

        // Hand this trip's values back to Socialite, which does its own state comparison and sends the verifier.
        $request->session()->put(['state' => $flow['state'], 'code_verifier' => $flow['verifier']]);

        try {
            return $this->provider($request)->identity($flow['nonce']);
        } catch (InvalidStateException) {
            throw new GoogleSignInException('invalid_state');
        } finally {
            $request->session()->forget(['state', 'code_verifier']);
        }
    }

    private function openFlows(Request $request): array
    {
        $oldest = now()->getTimestamp() - self::TTL_SECONDS;

        return array_filter(
            (array) $request->session()->get(self::SESSION_KEY, []),
            fn ($flow) => is_array($flow) && ($flow['started_at'] ?? 0) >= $oldest,
        );
    }

    private function provider(Request $request): GoogleProvider
    {
        if (! $this->config->hasCredentials()) {
            throw new GoogleSignInException('misconfigured', 'missing_credentials');
        }

        /** @var GoogleProvider $provider */
        $provider = Socialite::buildProvider(GoogleProvider::class, [
            'client_id' => $this->config->clientId(),
            'client_secret' => $this->config->clientSecret(),
            'redirect' => $this->config->callbackUrl(),
        ]);

        $provider->setRequest($request);
        $provider->setScopes(['openid', 'email', 'profile']);
        $provider->enablePKCE();

        return $provider;
    }
}
