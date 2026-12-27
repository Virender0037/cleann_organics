<?php

namespace App\Services\Finance;

use App\Models\Order;
use App\Models\Refund;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * What each order brought in and what of it went back, in whole paise. Every revenue figure of the shop is a sum over
 * this one table, so the dashboard, reports, customer pages and CSV files cannot disagree.
 *
 * - collected_paise: the payment received. Taken from the payment, because an order total becomes smaller when lines
 *   are cancelled later; from the order itself only where an old order has no payment amount.
 * - refunded_paise: refunds that were PROCESSED. Waiting, approved, sent and failed refunds take nothing off. An order
 *   marked refunded before refunds were recorded one by one counts as refunded in full.
 * - net_paise: collected − refunded.
 *
 * A second payment for the same order is not in here: it is the customer's money (see Ledger). Razorpay Test Mode is
 * left out by the callers' Order::genuine().
 */
class OrderMoney
{
    /** SQL for a decimal rupee column as whole paise. $column must never come from user input. */
    public static function paise(string $column): string
    {
        return "CAST(ROUND($column * 100) AS ".(DB::connection()->getDriverName() === 'sqlite' ? 'INTEGER' : 'SIGNED').')';
    }

    /** One row per order of $orders: id, user_id, created_at, payment_method, payment_status, order_status, order_paise, collected_paise, refunded_paise, net_paise, waiting_paise. */
    public static function rows(Builder $orders): QueryBuilder
    {
        $total = self::paise('orders.grand_total');
        $paid = self::paid();
        $waiting = "'".implode("', '", [Refund::PENDING, Refund::APPROVED, Refund::PROCESSING])."'";

        $facts = (clone $orders)->reorder()->toBase()->select([
            'orders.id', 'orders.user_id', 'orders.created_at', 'orders.payment_method', 'orders.payment_status', 'orders.order_status',
        ])->selectRaw(self::paise('orders.subtotal').' as subtotal_paise, '.self::paise('orders.discount_amount').' as discount_paise, '
            .self::paise('orders.shipping_amount').' as shipping_paise, '.self::paise('orders.tax_amount')." as tax_paise, $total as order_paise,
            CASE WHEN orders.payment_status IN ('paid', 'partially_refunded', 'refunded') THEN COALESCE($paid, $total) ELSE 0 END as collected_paise,
            COALESCE(".self::refunds("'".Refund::PROCESSED."'").', 0) as processed_paise,
            COALESCE('.self::refunds($waiting).', 0) as waiting_paise');

        $refunded = "CASE WHEN payment_status = 'refunded' AND processed_paise = 0 THEN collected_paise ELSE processed_paise END";

        $rows = DB::query()->fromSub($facts, 'facts')->select('facts.*')
            ->selectRaw("$refunded as refunded_paise, collected_paise - $refunded as net_paise");

        return DB::query()->fromSub($rows, 'order_money');
    }

    /**
     * Net amount in rupees of the orders of one customer, as a column of a users query. Written without a derived
     * table, because MariaDB does not let one refer to the row outside it. Orders refunded in full add nothing.
     */
    public static function spentBy(string $userColumn = 'users.id'): Builder
    {
        $total = self::paise('orders.grand_total');

        return Order::query()->revenue()->whereColumn('orders.user_id', $userColumn)
            ->selectRaw('COALESCE(SUM(COALESCE('.self::paid().", $total) - COALESCE(".self::refunds("'".Refund::PROCESSED."'").', 0)), 0) / 100.0');
    }

    private static function paid(): string
    {
        return '(SELECT SUM('.self::paise('payments.amount').") FROM payments WHERE payments.order_id = orders.id AND payments.status IN ('paid', 'refunded'))";
    }

    private static function refunds(string $states): string
    {
        return "(SELECT SUM(refunds.amount_paise) FROM refunds WHERE refunds.order_id = orders.id AND refunds.is_test = 0 AND refunds.is_duplicate_payment = 0 AND refunds.status IN ($states))";
    }
}
