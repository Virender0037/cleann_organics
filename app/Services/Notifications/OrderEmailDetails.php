<?php

namespace App\Services\Notifications;

use App\Models\EmailDelivery;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shipment;

/** The order table under an order email: items, amounts and address as saved on the order. Read when the message is sent. */
final class OrderEmailDetails
{
    private const WITH_ADDRESS = ['order_placed', 'order_confirmed', 'order_packed', 'order_shipped', 'order_out_for_delivery', 'admin_new_order'];

    private const WITHOUT_ADDRESS = ['payment_received', 'payment_failed', 'payment_rejected', 'order_delivered', 'order_cancelled', 'admin_payment_received', 'admin_payment_failed', 'admin_payment_check'];

    /** @return array{items: list<array{0: string, 1: string}>, totals: list<array{0: string, 1: string}>, address: ?string}|null */
    public static function for(EmailDelivery $delivery): ?array
    {
        if (! in_array($delivery->type, [...self::WITH_ADDRESS, ...self::WITHOUT_ADDRESS], true)) {
            return null;
        }

        $order = match ($delivery->subject_type) {
            'Order' => Order::find($delivery->subject_id),
            'Payment' => Payment::find($delivery->subject_id)?->order,
            'Shipment' => Shipment::find($delivery->subject_id)?->order,
            default => null,
        };

        return $order ? self::of($order, in_array($delivery->type, self::WITH_ADDRESS, true)) : null;
    }

    /** Invented values for previews and test messages. */
    public static function example(string $type): ?array
    {
        return match (true) {
            in_array($type, self::WITH_ADDRESS, true) => self::EXAMPLE + ['address' => "Asha Verma\n12 Example Street\nNew Delhi, Delhi 110001"],
            in_array($type, self::WITHOUT_ADDRESS, true) => self::EXAMPLE + ['address' => null],
            default => null,
        };
    }

    private const EXAMPLE = ['items' => [['Bamboo Steel Bottle × 1', '₹549.00']], 'totals' => [['Subtotal', '₹549.00'], ['Shipping', 'Free'], ['Total', '₹549.00'], ['Payment method', 'Cash on Delivery']]];

    private static function of(Order $order, bool $address): array
    {
        $money = fn ($amount): string => '₹'.number_format((float) $amount, 2);
        $items = [];

        foreach ($order->items()->where('quantity', '>', 0)->get() as $item) {
            $option = $item->variant_size && ! str_contains((string) $item->product_name, $item->variant_size) ? ' ('.$item->variant_size.')' : '';
            $items[] = [$item->product_name.$option.' × '.$item->quantity, $money($item->total_price)];
        }

        $totals = [['Subtotal', $money($order->subtotal)]];

        if ((float) $order->discount_amount > 0) {
            $totals[] = ['Discount', '−'.$money($order->discount_amount)];
        }

        $totals[] = ['Shipping', (float) $order->shipping_amount > 0 ? $money($order->shipping_amount) : 'Free'];

        // Tax is listed only when it was added on top; otherwise the prices already include it.
        if ((float) $order->tax_amount > 0 && abs((float) $order->subtotal - (float) $order->discount_amount + (float) $order->shipping_amount + (float) $order->tax_amount - (float) $order->grand_total) < 0.01) {
            $totals[] = ['Tax', $money($order->tax_amount)];
        }

        $totals[] = ['Total', $money($order->grand_total)];
        $totals[] = ['Payment method', $order->paymentMethodLabel()];

        $lines = array_filter([
            $order->shipping_name, $order->shipping_address_line_1, $order->shipping_address_line_2,
            trim(implode(', ', array_filter([$order->shipping_city, $order->shipping_state])).' '.$order->shipping_pincode),
        ], filled(...));

        return ['items' => $items, 'totals' => $totals, 'address' => $address && $lines !== [] ? implode("\n", $lines) : null];
    }
}
