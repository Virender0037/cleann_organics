<?php

namespace App\Services\Notifications;

use App\Jobs\SendTransactionalEmail;
use App\Models\EmailDelivery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Announces something that happened. The row is written inside the caller's database transaction, so an event that rolls
 * back is never announced; the message leaves only after the commit. The unique (event, recipient) pair means a repeated
 * webhook or a second click never sends it twice. A problem here never breaks the order or refund that caused it.
 */
class Notifier
{
    public function __construct(private NotificationTemplates $templates) {}

    /** @param array<string, string|null> $variables */
    public function customer(string $type, ?string $email, Model $about, array $variables, string $moment = ''): void
    {
        $this->announce($type, $email ? [$email] : [], $about, $variables, $moment);
    }

    /** @param array<string, string|null> $variables */
    public function admins(string $type, Model $about, array $variables, string $moment = ''): void
    {
        $this->announce($type, $this->templates->adminRecipients(), $about, $variables, $moment);
    }

    private function announce(string $type, array $emails, Model $about, array $variables, string $moment): void
    {
        try {
            if ($emails === [] || ! $this->templates->enabled($type)) {
                return;
            }

            $event = $type.':'.strtolower(class_basename($about)).':'.$about->getKey().($moment === '' ? '' : ':'.$moment);

            foreach ($emails as $email) {
                $this->queue($type, $event, $email, $about, array_map(fn ($value) => (string) $value, $variables));
            }
        } catch (Throwable $e) {
            Log::error('notification.not_recorded', ['type' => $type, 'exception' => $e::class]);
        }
    }

    private function queue(string $type, string $event, string $email, Model $about, array $variables): void
    {
        $delivery = new EmailDelivery([
            'type' => $type, 'event_key' => $event, 'recipient_hash' => hash_hmac('sha256', mb_strtolower($email), (string) config('app.key')),
            'recipient' => $email, 'variables' => $variables, 'subject_type' => class_basename($about), 'subject_id' => $about->getKey(), 'status' => EmailDelivery::QUEUED,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // insertOrIgnore instead of catching the duplicate error: the caller's transaction must stay usable.
        if (EmailDelivery::query()->insertOrIgnore($delivery->getAttributes()) === 0) {
            return;
        }

        $id = EmailDelivery::where('event_key', $event)->where('recipient_hash', $delivery->recipient_hash)->value('id');
        DB::afterCommit(fn () => self::dispatch($id));
    }

    public static function dispatch(int $id): void
    {
        if (config('mail.notifications_queue')) {
            SendTransactionalEmail::dispatch($id);
        } elseif (app()->runningInConsole() && ! app()->runningUnitTests()) {
            SendTransactionalEmail::dispatchSync($id);
        } else {
            SendTransactionalEmail::dispatchAfterResponse($id); // the customer never waits for the mail server
        }
    }
}
