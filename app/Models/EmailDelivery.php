<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;

/** One notification to one address. "Accepted" means the mail server took it, not that it reached the inbox. */
class EmailDelivery extends Model
{
    public const QUEUED = 'queued';

    public const SENDING = 'sending';

    public const ACCEPTED = 'accepted';

    public const FAILED = 'failed';

    public const RETRYING = 'retrying';

    public const LABELS = [self::QUEUED => 'Queued', self::SENDING => 'Sending', self::ACCEPTED => 'Accepted by the mail server', self::FAILED => 'Failed', self::RETRYING => 'Retrying'];

    public const MAX_ATTEMPTS = 3;

    protected $guarded = ['id'];

    protected $hidden = ['recipient', 'variables', 'recipient_hash'];

    protected $casts = ['recipient' => 'encrypted', 'variables' => 'encrypted:array', 'last_attempt_at' => 'datetime', 'accepted_at' => 'datetime', 'attempts' => 'integer'];

    /** a•••@example.com */
    public function maskedRecipient(): string
    {
        try {
            [$name, $domain] = explode('@', (string) $this->recipient, 2) + [1 => ''];
        } catch (DecryptException) {
            return 'unreadable';
        }

        return mb_substr($name, 0, 1).'•••@'.$domain;
    }
}
