<?php

namespace App\Services\Finance;

use App\Models\Order;
use App\Models\Refund;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * What refunds take off the sales of single products, at item price (before coupons and shipping, like those sales).
 *
 * - A refund for a return belongs to the units that were accepted back.
 * - A refund for cancelled items takes nothing off here: those units already left the order lines.
 * - Any other partial refund is spread over the lines of the order by their value.
 * - Orders refunded in full are not sales at all (Order::revenue()).
 */
class ItemSales
{
    /**
     * @param  Builder  $orders  The orders of the report; only those partly refunded matter.
     * @return array<string, array{product_id: ?int, name: ?string, paise: int, units: int}> keyed by product id and name
     */
    public static function givenBack(Builder $orders): array
    {
        $back = [];

        (clone $orders)->reorder()->where('orders.payment_status', 'partially_refunded')
            ->with(['items', 'refunds' => fn ($query) => $query->processed()->genuine()->where('is_duplicate_payment', false), 'refunds.returnRequest.items', 'refunds.cancellation'])
            ->lazyById(200, 'orders.id', 'id')
            ->each(function (Order $order) use (&$back) {
                $lines = $order->items->keyBy('id');
                $value = $lines->map(fn ($item) => Money::paise($item->total_price))->all();
                $taken = [];

                foreach ($order->refunds as $refund) {
                    /** @var Refund $refund */
                    if ($refund->cancellation?->scope === 'partial') {
                        continue;
                    }

                    if ($refund->returnRequest) {
                        foreach ($refund->returnRequest->items as $returned) {
                            if ($returned->accepted_quantity > 0 && $line = $lines->get($returned->order_item_id)) {
                                $taken[$line->id]['paise'] = ($taken[$line->id]['paise'] ?? 0) + intdiv($value[$line->id] * $returned->accepted_quantity, max(1, $line->quantity));
                                $taken[$line->id]['units'] = ($taken[$line->id]['units'] ?? 0) + $returned->accepted_quantity;
                            }
                        }

                        continue;
                    }

                    $share = intdiv(array_sum($value) * $refund->amount_paise, max(1, Money::paise($order->grand_total)));

                    foreach (Money::split($share, $value) as $id => $paise) {
                        $taken[$id]['paise'] = ($taken[$id]['paise'] ?? 0) + $paise;
                    }
                }

                foreach ($taken as $id => $part) {
                    $key = $lines[$id]->product_id.'|'.$lines[$id]->product_name;
                    $back[$key] ??= ['product_id' => $lines[$id]->product_id, 'name' => $lines[$id]->product_name, 'paise' => 0, 'units' => 0];
                    $back[$key]['paise'] += min($value[$id], $part['paise'] ?? 0);
                    $back[$key]['units'] += $part['units'] ?? 0;
                }
            });

        return $back;
    }
}
