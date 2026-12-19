<?php

namespace App\Services\Payment;

use App\Models\PaymentGatewaySetting;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;

/**
 * The single place that decides which Razorpay credentials apply. Everything else (RazorpayService, checkout,
 * the payment page, the webhook, the admin screen) asks this class.
 *
 * Precedence:
 *  1. A saved Admin → Settings → Payment Gateway → Razorpay row is authoritative, including "disabled": the
 *     .env values are then ignored completely, so an explicit admin "off" can't be undone by environment defaults.
 *  2. No saved row (the state before this feature): the .env values RAZORPAY_KEY_ID / RAZORPAY_KEY_SECRET /
 *     RAZORPAY_WEBHOOK_SECRET behave exactly as before. Enabled when key id and secret are set; the mode follows
 *     the key prefix (rzp_live_ = live, otherwise test).
 *
 * New payments use the current mode. A payment that already exists is always handled with the mode it was created
 * in (payments.gateway_mode), so switching mode or rotating a key never strands a pending payment. Read fresh from
 * the database on each request (no cache to invalidate): it is only needed on checkout/payment requests.
 */
class RazorpayConfig
{
    public const GATEWAY = 'razorpay';

    public const MODES = ['test', 'live'];

    private bool $loaded = false;

    private ?PaymentGatewaySetting $settings = null;

    public function settings(): ?PaymentGatewaySetting
    {
        if (! $this->loaded) {
            $this->loaded = true;
            try {
                $this->settings = PaymentGatewaySetting::query()->where('gateway', self::GATEWAY)->first();
            } catch (QueryException) {
                // Before the migration has run on a server: behave exactly as the .env-only version did.
                $this->settings = null;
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

    public function mode(): string
    {
        if ($settings = $this->settings()) {
            return in_array($settings->mode, self::MODES, true) ? $settings->mode : 'test';
        }

        return str_starts_with((string) config('services.razorpay.key'), 'rzp_live_') ? 'live' : 'test';
    }

    /**
     * The mode of payments made before payments.gateway_mode existed: they all used the .env key, so its prefix says
     * which. Null when no .env key is left to tell.
     */
    public function legacyMode(): ?string
    {
        $key = (string) config('services.razorpay.key');

        return match (true) {
            str_starts_with($key, 'rzp_live_') => 'live',
            str_starts_with($key, 'rzp_test_') => 'test',
            default => null,
        };
    }

    /** '' when none is saved, or when it can't be read any more (APP_KEY changed since it was saved). */
    public static function secret(PaymentGatewaySetting $settings, string $field): string
    {
        try {
            return (string) $settings->{$field};
        } catch (DecryptException) {
            return '';
        }
    }

    /**
     * Whether this shopper may start a new Razorpay payment. In Live Mode everyone may. In Test Mode no real money
     * moves, so on the live site an order "paid" that way would look genuine to an ordinary customer: there, only
     * the accounts in RAZORPAY_TEST_CUSTOMERS may. Local and automated-test environments are not restricted.
     */
    public function isOfferedTo(?User $user, ?string $mode = null): bool
    {
        return $this->isEnabled()
            && (($mode ?? $this->mode()) === 'live' || ! $this->restrictsTestMode() || $this->isTestCustomer($user));
    }

    /** True on any real deployment (everything except local and testing). */
    public function restrictsTestMode(): bool
    {
        return ! app()->environment('local', 'testing');
    }

    /** @return list<string> Lower-case emails from RAZORPAY_TEST_CUSTOMERS. */
    public function testCustomers(): array
    {
        $emails = array_map(fn ($email) => mb_strtolower(trim($email)), explode(',', (string) config('services.razorpay.test_customers')));

        return array_values(array_filter($emails));
    }

    private function isTestCustomer(?User $user): bool
    {
        return $user !== null && in_array(mb_strtolower((string) $user->email), $this->testCustomers(), true);
    }

    /** Whether Razorpay is switched on with usable credentials. Who may use it: isOfferedTo(). */
    public function isEnabled(): bool
    {
        $settings = $this->settings();

        if ($settings && ! $settings->enabled) {
            return false;
        }

        return $this->credentials()->canTransact();
    }

    /** Credentials for a mode (default: the current one). A payment's own mode for anything already created. */
    public function credentials(?string $mode = null): RazorpayCredentials
    {
        $mode = in_array($mode, self::MODES, true) ? $mode : $this->mode();
        $settings = $this->settings();

        if ($settings) {
            return new RazorpayCredentials(
                mode: $mode,
                keyId: (string) $settings->{$mode.'_key_id'},
                keySecret: self::secret($settings, $mode.'_key_secret'),
                webhookSecret: self::secret($settings, $mode.'_webhook_secret'),
                previousKeyId: (string) $settings->{$mode.'_previous_key_id'},
                previousKeySecret: self::secret($settings, $mode.'_previous_key_secret'),
            );
        }

        $envKey = (string) config('services.razorpay.key');
        $envMode = str_starts_with($envKey, 'rzp_live_') ? 'live' : 'test';

        // .env holds one set of credentials; they belong to the mode their key prefix says.
        if ($mode !== $envMode) {
            return new RazorpayCredentials($mode, '', '', '', '', '');
        }

        return new RazorpayCredentials(
            mode: $mode,
            keyId: $envKey,
            keySecret: (string) config('services.razorpay.secret'),
            webhookSecret: (string) config('services.razorpay.webhook_secret'),
            previousKeyId: '',
            previousKeySecret: '',
        );
    }

    /** Every webhook secret that may sign an incoming webhook, by mode (pending payments of either mode). */
    public function webhookSecrets(): array
    {
        $secrets = [];

        foreach (self::MODES as $mode) {
            $secret = $this->credentials($mode)->webhookSecret;

            if ($secret !== '') {
                $secrets[$mode] = $secret;
            }
        }

        return $secrets;
    }

    /** The webhook URL to register in the Razorpay Dashboard, on the canonical host when one is configured. */
    public function webhookUrl(): string
    {
        $path = route('webhooks.razorpay', absolute: false);
        $host = config('app.canonical_host');

        return is_string($host) && $host !== '' ? 'https://'.$host.$path : url($path);
    }
}
