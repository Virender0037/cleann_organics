<?php

namespace Tests\Concerns;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

/**
 * Laravel skips CSRF validation while running unit tests. Session-expiry tests need the real check, so this swaps
 * in the framework's own middleware with only that skip turned off.
 */
trait EnforcesCsrf
{
    protected function enforceCsrf(): void
    {
        $this->app->bind(ValidateCsrfToken::class, fn (Application $app) => new class($app, $app->make(Encrypter::class)) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    /** The current session's CSRF token, as the page would have rendered it. */
    protected function sessionToken(): string
    {
        return (string) $this->app['session']->token();
    }
}
