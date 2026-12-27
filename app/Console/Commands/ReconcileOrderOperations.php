<?php

namespace App\Console\Commands;

use App\Models\OrderCancellation;
use App\Models\Refund;
use App\Services\Orders\CancellationService;
use App\Services\Orders\NotAllowed;
use App\Services\Orders\RefundService;
use Illuminate\Console\Command;

/** Settles refunds and courier cancellations whose answer was lost. Only asks; never sends a refund and never cancels again. */
class ReconcileOrderOperations extends Command
{
    protected $signature = 'orders:reconcile {--limit=50}';

    protected $description = 'Ask Razorpay and NimbusPost how unfinished refunds and shipment cancellations ended';

    public function handle(RefundService $refunds, CancellationService $cancellations): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $settled = $waiting = 0;
        $try = function (callable $work) use (&$settled, &$waiting) {
            try {
                $work() ? $settled++ : $waiting++;
            } catch (NotAllowed) {
                $waiting++;
            }
        };

        // The oldest first, a few minutes after sending: the webhook usually gets there earlier.
        Refund::where('status', Refund::PROCESSING)->where('sent_at', '<', now()->subMinutes(5))->orderBy('sent_at')->limit($limit)->get()
            ->each(fn (Refund $refund) => $try(fn () => $refunds->check($refund)->status !== Refund::PROCESSING));
        OrderCancellation::where('status', OrderCancellation::PROCESSING)->where('courier_asked_at', '<', now()->subMinutes(2))->orderBy('id')->limit($limit)->get()
            ->each(fn (OrderCancellation $cancellation) => $try(fn () => $cancellations->recover($cancellation)->status !== OrderCancellation::PROCESSING));

        $this->info("Settled {$settled}, still waiting {$waiting}.");

        return self::SUCCESS;
    }
}
