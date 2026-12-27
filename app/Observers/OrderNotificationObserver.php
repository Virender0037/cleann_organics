<?php

namespace App\Observers;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Notifications\Notifier;
use Illuminate\Database\Eloquent\Model;

/** Order and payment events that customers and admins can be told about. Razorpay Test Mode payments are never announced as real money. */
class OrderNotificationObserver
{
    public function __construct(private Notifier $notifier) {}

    public function created(Model $model): void
    {
        if ($model instanceof Order) {
            $this->notifier->customer('order_placed', $model->user?->email, $model, self::variables($model));
            $this->notifier->admins('admin_new_order', $model, ['order_url' => route('admin.sales.orders.show', $model)] + self::variables($model));
        }
    }

    public function updated(Model $model): void
    {
        if ($model instanceof Payment) {
            if ($model->wasChanged('status') && $model->status === 'paid' && ! $model->isTestMode() && $model->order) {
                $this->notifier->customer('payment_received', $model->order->user?->email, $model, self::variables($model->order));
            }

            return;
        }

        if (! $model instanceof Order || ! $model->wasChanged('order_status')) {
            return;
        }

        if ($model->order_status === 'shipped') {
            $shipment = $model->activeShipment()->first();
            $this->notifier->customer('order_shipped', $model->user?->email, $model, ['courier' => $shipment?->courier_name ?: 'our courier', 'tracking_reference' => $shipment?->awb_number ?: 'not available'] + self::variables($model));
        } elseif ($model->order_status === 'delivered') {
            $this->notifier->customer('order_delivered', $model->user?->email, $model, self::variables($model));
        }
    }

    /** @return array<string, string> */
    public static function variables(Order $order): array
    {
        return [
            'customer_name' => $order->user?->name ?? 'Customer',
            'order_number' => $order->order_number,
            'order_amount' => '₹'.number_format((float) $order->grand_total, 2),
            'payment_method' => $order->paymentMethodLabel(),
            'order_url' => route('orders.show', $order),
        ];
    }
}
