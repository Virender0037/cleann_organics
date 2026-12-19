<?php

namespace App\Services\Payment;

/** One mode's Razorpay credentials. Never logged, never rendered (only keyId is public, for Checkout.js). */
final class RazorpayCredentials
{
    public function __construct(
        public readonly string $mode,
        public readonly string $keyId,
        public readonly string $keySecret,
        public readonly string $webhookSecret,
        public readonly string $previousKeyId,
        public readonly string $previousKeySecret,
    ) {}

    /** Key id and secret present, and the key belongs to this mode. */
    public function canTransact(): bool
    {
        return $this->keyId !== '' && $this->keySecret !== '' && self::keyMatchesMode($this->keyId, $this->mode);
    }

    /** Ready to be switched on from the admin screen: transactable and a webhook secret is set. */
    public function isComplete(): bool
    {
        return $this->canTransact() && $this->webhookSecret !== '';
    }

    /** Secrets that may have signed a checkout response: the current key's, then the key it replaced. */
    public function signingSecrets(): array
    {
        return array_values(array_filter([$this->keySecret, $this->previousKeySecret], fn ($s) => $s !== ''));
    }

    public static function keyMatchesMode(string $keyId, string $mode): bool
    {
        return str_starts_with($keyId, $mode === 'live' ? 'rzp_live_' : 'rzp_test_');
    }

    /** rzp_test_••••AbCd: enough to recognise a key without revealing it. */
    public static function mask(?string $value): string
    {
        $value = (string) $value;

        if ($value === '') {
            return '';
        }

        if (preg_match('/^(rzp_(?:test|live)_)(.*)$/', $value, $m)) {
            return $m[1].'••••'.substr($m[2], -4);
        }

        return '••••'.substr($value, -4);
    }
}
