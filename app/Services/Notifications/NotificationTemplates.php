<?php

namespace App\Services\Notifications;

use App\Models\Setting;
use App\Services\Mail\MailConfig;

/**
 * The text of each notification: the shop's own wording, or the default. Templates are plain text with {placeholders}
 * that are swapped by a simple search and replace. Nothing in them is ever run, and everything is escaped when shown.
 */
class NotificationTemplates
{
    public const GROUP = 'notifications';

    public const SUBJECT_LIMIT = 150;

    public const BODY_LIMIT = 4000;

    public function enabled(string $type): bool
    {
        return NotificationCatalog::get($type) !== null && ($this->saved($type, 'enabled') === '1');
    }

    /** @return array{subject: string, body: string, customised: bool} */
    public function text(string $type): array
    {
        $default = NotificationCatalog::get($type);
        $subject = $this->saved($type, 'subject');
        $body = $this->saved($type, 'body');

        return ['subject' => $subject ?: $default['subject'], 'body' => $body ?: $default['body'], 'customised' => filled($subject) || filled($body)];
    }

    public function save(string $type, array $values): void
    {
        Setting::setMany(self::GROUP, collect($values)->mapWithKeys(fn ($value, $field) => [self::key($type, $field) => $value ?? ''])->all());
        Setting::forget(self::GROUP);
    }

    /** Placeholders in a text that this notification does not offer. */
    public function unknownPlaceholders(string $type, string $text): array
    {
        preg_match_all('/\{([^{}\s]*)\}/', $text, $found);

        return array_values(array_unique(array_diff($found[1], NotificationCatalog::get($type)['variables'])));
    }

    /**
     * @param  array<string, string>  $variables
     * @return array{subject: string, body: string}
     */
    public function render(string $type, array $variables, ?string $subject = null, ?string $body = null): array
    {
        $text = $this->text($type);
        $variables += ['site_name' => $this->siteName(), 'support_email' => $this->supportEmail()];
        $pairs = [];

        foreach (NotificationCatalog::get($type)['variables'] as $name) {
            $pairs['{'.$name.'}'] = (string) ($variables[$name] ?? '');
        }

        return [
            // One line: a line break in a subject could add mail headers.
            'subject' => trim(preg_replace('/[\r\n\t]+/', ' ', strtr($subject ?? $text['subject'], $pairs))),
            'body' => strtr($body ?? $text['body'], $pairs), // strtr never replaces inside what it has just inserted
        ];
    }

    /** @return list<string> */
    public function adminRecipients(): array
    {
        $emails = preg_split('/[\s,;]+/', (string) (Setting::cached(self::GROUP)['notify.admin_recipients'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_filter(array_map('mb_strtolower', $emails), fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false)));
    }

    public function saveAdminRecipients(string $emails): void
    {
        Setting::setMany(self::GROUP, ['notify.admin_recipients' => $emails]);
        Setting::forget(self::GROUP);
    }

    public function siteName(): string
    {
        return Setting::cached('general')['site_name'] ?? null ?: 'Cleann Organics';
    }

    public function supportEmail(): string
    {
        app(MailConfig::class)->apply();

        return (string) (Setting::cached('general')['company_email'] ?? null ?: config('mail.from.address'));
    }

    private function saved(string $type, string $field): ?string
    {
        return Setting::cached(self::GROUP)[self::key($type, $field)] ?? null;
    }

    private static function key(string $type, string $field): string
    {
        return 'notify.'.$type.'.'.$field;
    }
}
