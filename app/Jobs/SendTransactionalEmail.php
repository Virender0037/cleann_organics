<?php

namespace App\Jobs;

use App\Mail\TransactionalMail;
use App\Models\EmailDelivery;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\OrderEmailDetails;
use App\Support\MailDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Sends one recorded notification. Failures are kept on the row and tried again by notifications:retry, not by the queue. */
class SendTransactionalEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public int $deliveryId) {}

    public function handle(NotificationTemplates $templates): void
    {
        // Claimed in one statement, so two workers can never both send it.
        $claimed = EmailDelivery::whereKey($this->deliveryId)->whereIn('status', [EmailDelivery::QUEUED, EmailDelivery::RETRYING])
            ->update(['status' => EmailDelivery::SENDING, 'last_attempt_at' => now(), 'attempts' => DB::raw('attempts + 1')]);

        if ($claimed === 0 || ! ($delivery = EmailDelivery::find($this->deliveryId))) {
            return;
        }

        $catalog = NotificationCatalog::get($delivery->type);

        if ($catalog === null || MailDelivery::discardsMessages()) {
            $this->giveUp($delivery, $catalog === null ? 'This notification no longer exists.' : 'Email is not set up or is switched off.');

            return;
        }

        try {
            $variables = $delivery->variables ?? [];
            $text = $templates->render($delivery->type, $variables);
            Mail::to($delivery->recipient)->send(new TransactionalMail($text['subject'], $text['body'], $catalog['button'], $variables['order_url'] ?? null, details: OrderEmailDetails::for($delivery)));
        } catch (Throwable $e) {
            // The mail server's own words can contain addresses and user names: only the kind of error is logged.
            Log::warning('notification.not_sent', ['delivery' => $delivery->id, 'exception' => $e::class]);
            $this->giveUp($delivery, 'The mail server could not be reached or refused the message.');

            return;
        }

        $delivery->update(['status' => EmailDelivery::ACCEPTED, 'accepted_at' => now(), 'last_error' => null]);
    }

    private function giveUp(EmailDelivery $delivery, string $why): void
    {
        $delivery->update(['status' => EmailDelivery::FAILED, 'last_error' => $why]);
    }
}
