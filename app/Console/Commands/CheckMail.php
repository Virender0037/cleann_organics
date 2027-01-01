<?php

namespace App\Console\Commands;

use App\Services\Mail\MailConfig;
use App\Support\MailDelivery;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/** Shows the effective mail settings without secrets. Read-only, unless --to sends one real test message. */
class CheckMail extends Command
{
    protected $signature = 'mail:check {--to= : Send one test message to this address}';

    protected $description = 'Show the effective mail settings (no secrets); --to=address sends a test message';

    public function handle(MailConfig $config): int
    {
        $config->apply();
        $this->line('Settings in use: '.['admin' => 'saved in admin (Settings → Email)', 'off' => 'switched off in admin', 'environment' => 'MAIL_* in .env'][$config->source()]);
        $mailer = (string) config('mail.default');
        $smtp = (array) config("mail.mailers.{$mailer}");
        $set = fn ($value) => filled($value) ? 'set' : 'MISSING';

        $rows = [['Mailer (MAIL_MAILER)', $mailer]];

        if (($smtp['transport'] ?? '') === 'smtp') {
            array_push($rows, ['Host', $smtp['host'] ?? ''], ['Port', $smtp['port'] ?? ''], ['Scheme', $smtp['scheme'] ?? '(automatic)'],
                ['Username', $set($smtp['username'] ?? null)], ['Password', $set($smtp['password'] ?? null)]);
        }

        array_push($rows, ['From address', config('mail.from.address')], ['From name', config('mail.from.name')]);
        $this->table(['Setting', 'Value'], $rows);

        if ($problem = MailDelivery::problem()) {
            $this->error($problem);

            return self::FAILURE;
        }

        $to = (string) $this->option('to');

        if ($to === '') {
            $this->info('The settings look complete. Add --to=your@address to send a real test message.');

            return self::SUCCESS;
        }

        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('--to is not a valid email address.');

            return self::INVALID;
        }

        try {
            Mail::raw('[TEST] This is a test message from '.config('app.name').'. If you can read it, password reset emails can be delivered too.',
                fn ($message) => $message->to($to)->subject('[TEST] '.config('app.name').' email test'));
        } catch (\Throwable $e) {
            // The exception text can contain the username, so only its type is shown.
            $this->error('The mail server did not accept the message ('.class_basename($e).'). Check host, port, username and password.');

            return self::FAILURE;
        }

        $this->info('The mail server accepted the message. Check the inbox, and the spam folder.');

        return self::SUCCESS;
    }
}
