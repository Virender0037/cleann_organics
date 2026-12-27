<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\OrderItem;
use App\Support\Money;

/**
 * What one line of an order is worth after its share of the coupon. The discount is shared over the lines by value,
 * and over the units of a line cumulatively, so cancelling or returning units one by one adds up to exactly the same
 * amount as doing it at once. GST is already inside the price and is only reported.
 */
class LineAmounts
{
    /** @var array<int, array{units: int, gross: int, discount: int, tax: int}> */
    private array $lines = [];

    public function __construct(Order $order)
    {
        $gross = $order->items->mapWithKeys(fn (OrderItem $item) => [$item->id => Money::paise($item->total_price)])->all();
        $discount = Money::split(min(Money::paise($order->discount_amount), array_sum($gross)), $gross);

        foreach ($order->items as $item) {
            $this->lines[$item->id] = ['units' => (int) $item->quantity, 'gross' => $gross[$item->id], 'discount' => $discount[$item->id], 'tax' => Money::paise($item->tax_amount)];
        }
    }

    /**
     * The value of $units units after $before units were already taken out.
     *
     * @return array{gross: int, discount: int, tax: int, net: int}
     */
    public function forUnits(int $itemId, int $units, int $before = 0): array
    {
        $line = $this->lines[$itemId];
        $part = fn (int $amount) => $line['units'] === 0 ? 0 : intdiv($amount * ($before + $units), $line['units']) - intdiv($amount * $before, $line['units']);
        $gross = $part($line['gross']);
        $discount = $part($line['discount']);

        return ['gross' => $gross, 'discount' => $discount, 'tax' => $part($line['tax']), 'net' => max(0, $gross - $discount)];
    }
}
