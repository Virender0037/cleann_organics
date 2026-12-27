<?php

namespace App\Support;

use App\Services\Mail\MailConfig;

/**
 * Whether this site is set up to deliver email at all (config/mail.php, i.e. MAIL_* in .env). It can't prove that a
 * message arrives; `php artisan mail:check --to=…` sends a real one.
 */
final class MailDelivery
{
    /** True when every message is thrown away (MAIL_MAILER=log or array): nothing sent can ever arrive. */
    public static function discardsMessages(): bool
    {
        app(MailConfig::class)->apply();
        $transport = (string) config('mail.mailers.'.config('mail.default').'.transport');

        return in_array($transport, ['', 'log', 'array'], true);
    }

    /** Why customers can't receive email, or null when nothing obvious is wrong. Never contains a credential. */
    public static function problem(): ?string
    {
        app(MailConfig::class)->apply();

        if (app(MailConfig::class)->source() === 'off') {
            return 'Email is switched off in Settings → Email: nothing is sent, including password resets.';
        }

        $mailer = (string) config('mail.default');
        $transport = (string) config("mail.mailers.{$mailer}.transport");

        if (self::discardsMessages()) {
            return "MAIL_MAILER is \"{$mailer}\": messages are not delivered to anyone.";
        }

        if ($transport === 'smtp' && blank(config("mail.mailers.{$mailer}.url"))
            && in_array((string) config("mail.mailers.{$mailer}.host"), ['', '127.0.0.1', 'localhost'], true)) {
            return 'MAIL_HOST is not set to a mail server.';
        }

        $from = (string) config('mail.from.address');

        if (filter_var($from, FILTER_VALIDATE_EMAIL) === false || str_ends_with($from, '@example.com')) {
            return 'MAIL_FROM_ADDRESS is not set to a real address.';
        }

        return null;
    }
}
