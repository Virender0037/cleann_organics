<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\Orders\UnpaidOrders;
use App\Services\Payment\RazorpayPaymentService;
use Illuminate\Console\Command;

/** Puts items of unpaid online orders back in stock, and finds payments that arrived after that. */
class ExpireUnpaidOrders extends Command
{
    protected $signature = 'orders:expire-unpaid {--limit=50}';

    protected $description = 'Ask Razorpay about online orders whose time to pay is over, and release the unpaid ones';

    public function handle(UnpaidOrders $unpaid, RazorpayPaymentService $payments): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $count = ['paid' => 0, 'released' => 0, 'kept' => 0, 'skipped' => 0];
        $silent = 0;

        // Unclear ones are asked about again every ten minutes, after those that were never checked.
        $overdue = UnpaidOrders::waiting()->where('payment_expires_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('payment_checked_at')->orWhere('payment_checked_at', '<', now()->subMinutes(10)))
            ->orderByRaw('CASE WHEN payment_checked_at IS NULL THEN 0 ELSE 1 END')->orderBy('payment_checked_at')->orderBy('id')->limit($limit)->get();

        foreach ($overdue as $order) {
            $count[$unpaid->settle($order)]++;

            // Razorpay is down: no need to wait for every single order.
            if (($silent = $unpaid->noAnswer ? $silent + 1 : 0) >= 3) {
                break;
            }
        }

        // A customer can finish paying on an old page, and the webhook may be lost: look again for two days.
        $late = 0;

        if ($silent < 3) {
            Order::where('payment_method', 'razorpay')->where('order_status', 'cancelled')->whereNotIn('payment_status', [...Order::MONEY_RECEIVED, 'refunded'])
                ->where('cancelled_at', '>', now()->subDays(2))->where(fn ($query) => $query->whereNull('payment_checked_at')->orWhere('payment_checked_at', '<', now()->subHour()))
                ->whereHas('payment', fn ($payment) => $payment->whereNotNull('gateway_order_id'))
                ->orderBy('payment_checked_at')->limit($limit)->get()
                ->each(function (Order $order) use ($payments, &$late) {
                    Order::whereKey($order->id)->update(['payment_checked_at' => now()]);
                    $late += $payments->reconcile($order) ? 1 : 0;
                });
        }

        $this->info("Released {$count['released']}, paid {$count['paid']}, unclear {$count['kept']}, late payments {$late}.");

        return self::SUCCESS;
    }
}
