<?php

namespace App\Console\Commands;

use App\Models\EmailDelivery;
use App\Services\Notifications\Notifier;
use Illuminate\Console\Command;

/** Sends failed notifications again: at most 3 attempts in all, and never one older than two days. */
class RetryNotifications extends Command
{
    protected $signature = 'notifications:retry {--limit=50}';

    protected $description = 'Retry notification emails that failed or never left (3 attempts, 2 days)';

    public function handle(): int
    {
        $ids = EmailDelivery::where('attempts', '<', EmailDelivery::MAX_ATTEMPTS)
            ->where('created_at', '>', now()->subDays(2))
            ->where(fn ($query) => $query
                ->where('status', EmailDelivery::FAILED)
                // The server stopped between recording and sending. "Sending" is retried too: the message may have left,
                // so in that rare case it can arrive twice, which is better than never.
                ->orWhere(fn ($query) => $query->whereIn('status', [EmailDelivery::QUEUED, EmailDelivery::SENDING, EmailDelivery::RETRYING])->where('updated_at', '<', now()->subMinutes(15))))
            ->orderBy('id')->limit(max(1, (int) $this->option('limit')))->pluck('id');

        foreach ($ids as $id) {
            if (EmailDelivery::whereKey($id)->where('status', '!=', EmailDelivery::ACCEPTED)->update(['status' => EmailDelivery::RETRYING])) {
                Notifier::dispatch($id);
            }
        }

        $this->info("Retried {$ids->count()} notification(s).");

        return self::SUCCESS;
    }
}
