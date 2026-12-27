<?php

namespace App\Services\Finance;

use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Money in and money out by the day it moved, in whole paise. This is the bank's view; OrderMoney is the order's view.
 * Real money only: Razorpay Test Mode payments and refunds are left out.
 *
 * kind: collection, duplicate (a second payment for the same order), refund, duplicate_refund.
 */
class Ledger
{
    public const METHODS = ['razorpay' => 'Razorpay', 'cod' => 'Cash on Delivery', 'bank_transfer' => 'Bank transfer', 'manual_upi' => 'Manual UPI', 'upi' => 'UPI (old)'];

    /** Rows: kind, order_id, method, paise (negative when it went out), at (UTC). */
    public static function entries(?Carbon $from = null, ?Carbon $to = null, ?string $method = null): Builder
    {
        $amount = OrderMoney::paise('payments.amount');
        $test = Payment::testMode()->select('payments.id');
        $received = 'COALESCE(payments.paid_at, payments.created_at)';
        // Orders marked refunded before each refund had its own record.
        $oldRefund = 'COALESCE(payments.refunded_at, payments.updated_at)';

        $legs = [
            [DB::table('payments')->whereIn('payments.status', ['paid', 'refunded'])->whereNotIn('payments.id', $test)
                ->selectRaw("'collection' as kind, payments.order_id, payments.payment_method as method, $amount as paise, $received as at"), $received, 'payments.payment_method'],
            [DB::table('payments')->join('orders', 'orders.id', '=', 'payments.order_id')->whereIn('payments.status', ['paid', 'refunded'])->whereNotIn('payments.id', $test)
                ->where(fn ($query) => $query->where('payments.status', 'refunded')->orWhere('orders.payment_status', 'refunded'))
                ->whereNotExists(fn ($query) => $query->from('refunds')->whereColumn('refunds.payment_id', 'payments.id')->where('refunds.is_duplicate_payment', 0)->where('refunds.status', Refund::PROCESSED))
                ->selectRaw("'refund' as kind, payments.order_id, payments.payment_method as method, -$amount as paise, $oldRefund as at"), $oldRefund, 'payments.payment_method'],
            [DB::table('duplicate_payments')->where('duplicate_payments.is_test', 0)
                ->selectRaw("'duplicate' as kind, duplicate_payments.order_id, 'razorpay' as method, duplicate_payments.amount_paise as paise, duplicate_payments.received_at as at"), 'duplicate_payments.received_at', null],
            [DB::table('refunds')->join('payments', 'payments.id', '=', 'refunds.payment_id')->where('refunds.is_test', 0)->where('refunds.status', Refund::PROCESSED)
                ->selectRaw("CASE WHEN refunds.is_duplicate_payment = 1 THEN 'duplicate_refund' ELSE 'refund' END as kind, refunds.order_id, payments.payment_method as method, -CAST(refunds.amount_paise AS ".(DB::connection()->getDriverName() === 'sqlite' ? 'INTEGER' : 'SIGNED').') as paise, refunds.processed_at as at'), 'refunds.processed_at', 'payments.payment_method'],
        ];

        $all = null;

        foreach ($legs as [$leg, $date, $column]) {
            if ($method !== null && $column === null && $method !== 'razorpay') {
                continue;
            }

            $leg->when($from, fn ($query) => $query->whereRaw("$date >= ?", [$from->toDateTimeString()]))
                ->when($to, fn ($query) => $query->whereRaw("$date <= ?", [$to->toDateTimeString()]))
                ->when($method !== null && $column !== null, fn ($query) => $query->where($column, $method));
            $all = $all ? $all->unionAll($leg) : $leg;
        }

        return DB::query()->fromSub($all, 'ledger');
    }

    /** @return array{gross: int, collections: int, duplicates: int, refunds: int, duplicate_refunds: int, net: int} */
    public static function totals(?Carbon $from = null, ?Carbon $to = null, ?string $method = null): array
    {
        $sums = self::entries($from, $to, $method)->selectRaw('kind, SUM(paise) as paise')->groupBy('kind')->pluck('paise', 'kind');
        [$in, $twice, $out, $twiceOut] = array_map(fn ($kind) => (int) ($sums[$kind] ?? 0), ['collection', 'duplicate', 'refund', 'duplicate_refund']);

        return ['collections' => $in, 'duplicates' => $twice, 'gross' => $in + $twice, 'refunds' => -$out, 'duplicate_refunds' => -$twiceOut, 'net' => $in + $twice + $out + $twiceOut];
    }
}
