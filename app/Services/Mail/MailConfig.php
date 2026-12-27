<?php

namespace App\Services\Mail;

use App\Models\IntegrationSetting;
use App\Models\User;
use App\Services\Integrations\IntegrationStore;
use Illuminate\Support\Facades\Mail;

/**
 * Which mail settings apply. With an SMTP host saved in Admin → Settings → Email, those settings send every message.
 * Without one, MAIL_* in .env keeps working as before. Email switched off in admin means nothing leaves the site,
 * whatever .env says: messages go to the `array` mailer, never to a log file (they contain password-reset links).
 */
class MailConfig
{
    public const MAILER = 'admin_smtp';

    private ?string $applied = null;

    /** The .env mailer, remembered before we change anything. */
    private ?array $original = null;

    public function __construct(private IntegrationStore $store) {}

    public function settings(): ?IntegrationSetting
    {
        return $this->store->get(IntegrationSetting::EMAIL);
    }

    /** 'admin', 'environment' or 'off' */
    public function source(): string
    {
        $settings = $this->settings();

        return match (true) {
            $settings === null => 'environment',
            ! $settings->enabled => 'off',
            filled($settings->option('host')) => 'admin',
            default => 'environment',
        };
    }

    /** Puts the current settings into config('mail'). Cheap to call again; rebuilds the mailer only after a change. */
    public function apply(): void
    {
        $settings = $this->settings();
        $source = $this->source();
        $version = $source.':'.$settings?->revision;

        if ($this->applied === $version || ($settings === null && $this->applied === null)) {
            return;
        }

        $this->original ??= ['default' => config('mail.default'), 'from' => config('mail.from'), 'reply_to' => config('mail.reply_to')];
        config(['mail.default' => $this->original['default'], 'mail.from' => $this->original['from'], 'mail.reply_to' => $this->original['reply_to']]);

        if ($source === 'off') {
            config(['mail.default' => 'array']);
        } elseif ($source === 'admin') {
            config([
                'mail.default' => self::MAILER,
                'mail.mailers.'.self::MAILER => ['transport' => self::MAILER],
                'mail.from' => ['address' => $settings->option('from_address'), 'name' => $settings->option('from_name') ?: config('app.name')],
                'mail.reply_to' => filled($settings->option('reply_to')) ? ['address' => $settings->option('reply_to'), 'name' => null] : null,
            ]);
        }

        $this->applied = $version;

        if (app()->resolved('mail.manager') && method_exists(Mail::getFacadeRoot(), 'forgetMailers')) {
            Mail::getFacadeRoot()->forgetMailers();
        }
    }

    /** For a long-running queue worker: settings saved since the last job apply to the next one. */
    public function refresh(): void
    {
        $this->store->forget();
        $this->apply();
    }

    /** Customers whose only way in, if Google Sign-In stops, is a password-reset email. */
    public function customersRelyingOnEmail(): int
    {
        return User::where('role', 'customer')->where('has_password', false)->where('status', 'active')->count();
    }
}
