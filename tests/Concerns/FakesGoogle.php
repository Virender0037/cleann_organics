<?php

namespace Tests\Concerns;

use App\Models\AuthProviderSetting;
use App\Services\Auth\Google\GoogleSignInConfig;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/**
 * MOCKED Google: the browser trip and the token endpoint are simulated, and any other outgoing request fails the
 * test. These tests prove our side of the protocol, not that real credentials work.
 */
trait FakesGoogle
{
    protected const CLIENT_ID = '123456789012-abcdefghijklmnopqrstuvwxyz012345.apps.googleusercontent.com';

    protected const CLIENT_SECRET = 'GOCSPX-test-secret-value';

    protected const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    protected function enableGoogle(array $overrides = []): AuthProviderSetting
    {
        $settings = AuthProviderSetting::query()->firstOrNew(['provider' => GoogleSignInConfig::PROVIDER]);
        $settings->forceFill($overrides + [
            'enabled' => true,
            'allow_registration' => true,
            'access_mode' => 'everyone',
            'client_id' => self::CLIENT_ID,
            'client_secret' => self::CLIENT_SECRET,
        ])->save();
        app(GoogleSignInConfig::class)->refresh(); // each real request reads the settings afresh

        return $settings;
    }

    /** Opens Google and returns the query parameters sent to it. */
    protected function openGoogle(string $url = '/auth/google/redirect'): array
    {
        return $this->paramsOf($this->get($url));
    }

    protected function paramsOf(TestResponse $response): array
    {
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $params);

        return $params;
    }

    /** Google answers the code exchange with an ID token for this account. */
    protected function googleReturns(array $params, array $claims = []): void
    {
        $payload = array_filter($claims + [
            'iss' => 'https://accounts.google.com',
            'aud' => $params['client_id'],
            'azp' => $params['client_id'],
            'sub' => '110000000000000000001',
            'email' => 'asha@gmail.com',
            'email_verified' => true,
            'name' => 'Asha Rao',
            'nonce' => $params['nonce'],
            'iat' => now()->getTimestamp(),
            'exp' => now()->addHour()->getTimestamp(),
        ], fn ($value) => $value !== null);
        $encode = fn (array $part) => rtrim(strtr(base64_encode(json_encode($part)), '+/', '-_'), '=');

        $this->fakeTokenEndpoint(Http::response([
            'access_token' => 'ya29.secret-access-token',
            'id_token' => $encode(['alg' => 'RS256']).'.'.$encode($payload).'.signature',
            'scope' => 'openid email profile',
            'token_type' => 'Bearer',
        ]));
    }

    protected function googleFails(int $status, array $body): void
    {
        $this->fakeTokenEndpoint(Http::response($body, $status));
    }

    protected function googleTimesOut(): void
    {
        $this->fakeTokenEndpoint(fn () => throw new ConnectionException('cURL error 28: timed out with client_secret=x'));
    }

    protected function fakeTokenEndpoint(mixed $response): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([self::TOKEN_URL => $response]);
    }

    protected function callbackWith(array $query): TestResponse
    {
        return $this->get('/auth/google/callback?'.http_build_query($query));
    }

    /** The whole trip: open Google, choose an account, come back. */
    protected function signInWithGoogle(array $claims = []): TestResponse
    {
        $params = $this->openGoogle();
        $this->googleReturns($params, $claims);

        return $this->callbackWith(['state' => $params['state'], 'code' => '4/one-time-code']);
    }
}
