<?php

namespace App\Services\Auth\Google;

/** A verified Google account: every field comes from an ID token that passed GoogleProvider's checks. */
final class GoogleIdentity
{
    public function __construct(
        public readonly string $subject,
        public readonly string $email,
        public readonly string $name,
    ) {}
}
