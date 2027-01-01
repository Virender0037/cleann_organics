<?php

namespace App\Observers;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Shipment;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\Notifier;
use Illuminate\Database\Eloquent\Model;

/**
 * Order, payment and shipment events that customers and admins can be told about, from the saved status itself: what is
 * not saved is not announced. Razorpay Test Mode payments are never announced as real money. "Shipped" and "delivered"
 * can come from an admin or from the courier; both use the order as the event, so the customer hears each only once.
 */
class OrderNotificationObserver
{
    public function __construct(private Notifier $notifier) {}

    public function created(Model $model): void
    {
        if ($model instanceof Order) {
            // Paid online: announced with the payment, so an order left at the payment page is never called "received".
            if ($model->payment_method !== 'razorpay') {
                $this->placed($model);
            }
        } elseif ($model instanceof Shipment) {
            $this->shipment($model);
        }
    }

    public function updated(Model $model): void
    {
        match (true) {
            $model instanceof Payment => $this->payment($model),
            $model instanceof Shipment && $model->wasChanged('status') => $this->shipment($model),
            $model instanceof Order && $model->wasChanged('order_status') => $this->order($model),
            default => null,
        };
    }

    private function placed(Order $order): void
    {
        $this->notifier->customer('order_placed', $order->user?->email, $order, self::variables($order));
        $this->notifier->admins('admin_new_order', $order, self::adminVariables($order));
    }

    private function order(Order $order): void
    {
        $email = $order->user?->email;

        match ($order->order_status) {
            'confirmed' => $this->notifier->customer('order_confirmed', $email, $order, self::variables($order)),
            'packed' => $this->notifier->customer('order_packed', $email, $order, self::variables($order)),
            'shipped' => $this->notifier->customer('order_shipped', $email, $order, self::courier($order->activeShipment()->first()) + self::variables($order)),
            'delivered' => $this->notifier->customer('order_delivered', $email, $order, self::variables($order)),
            // "Cancellation approved" says the same and comes from the same click: never both.
            // Never paid and never announced: an expired order needs no email either.
            'cancelled' => $order->isExpired() || app(NotificationTemplates::class)->enabled('cancellation_approved') ? null : $this->notifier->customer('order_cancelled', $email, $order, self::variables($order)),
            default => null,
        };
    }

    private function payment(Payment $payment): void
    {
        $order = $payment->order;

        if (! $order || $payment->isTestMode()) {
            return;
        }

        $email = $order->user?->email;
        $by = $payment->payment_method;

        if ($payment->wasChanged('submitted_at') && $payment->submitted_at && $payment->status === 'pending') {
            $this->notifier->admins('admin_payment_check', $payment, self::adminVariables($order), (string) $payment->submitted_at->getTimestamp());
        }

        if (! $payment->wasChanged('status')) {
            return;
        }

        match ($payment->status) {
            'paid' => [
                // Too late for a cancelled order: the payment is confirmed, the order is not.
                $by === 'razorpay' && $order->order_status !== 'cancelled' ? $this->placed($order) : null,
                $this->notifier->customer('payment_received', $email, $payment, self::variables($order)),
                // Cash and bank transfers are recorded by an admin: nobody needs an email about their own click.
                $by === 'razorpay' ? $this->notifier->admins('admin_payment_received', $payment, self::adminVariables($order)) : null,
            ],
            // At most one a day for an order, however often the customer tries.
            'failed' => $order->order_status === 'cancelled' ? null : [
                $this->notifier->customer('payment_failed', $email, $payment, self::variables($order), now()->toDateString()),
                $this->notifier->admins('admin_payment_failed', $payment, self::adminVariables($order), now()->toDateString()),
            ],
            'rejected' => $this->notifier->customer('payment_rejected', $email, $payment, ['reason' => $payment->admin_note ?: 'No matching payment has arrived.'] + self::variables($order), (string) $payment->rejected_at?->getTimestamp()),
            default => null,
        };
    }

    private function shipment(Shipment $shipment): void
    {
        $order = $shipment->order;

        // A parcel on its way back is no news of a delivery, and a cancelled order is not "shipped".
        if (! $order || $order->order_status === 'cancelled') {
            return;
        }

        $email = $order->user?->email;
        $with = self::courier($shipment) + self::variables($order);

        match ($shipment->status) {
            Shipment::IN_TRANSIT => $this->notifier->customer('order_shipped', $email, $order, $with),
            Shipment::OUT_FOR_DELIVERY => $this->notifier->customer('order_out_for_delivery', $email, $shipment, $with),
            Shipment::DELIVERED => $this->notifier->customer('order_delivered', $email, $order, $with),
            Shipment::FAILED, Shipment::CREATION_UNCONFIRMED => $this->notifier->admins('admin_shipment_failed', $shipment, [
                'reason' => $shipment->failure_reason ?: 'NimbusPost gave no reason.',
            ] + self::adminVariables($order), (string) $shipment->updated_at?->getTimestamp()),
            default => null,
        };
    }

    /** @return array<string, string> */
    private static function courier(?Shipment $shipment): array
    {
        return ['courier' => $shipment?->courier_name ?: 'our courier', 'tracking_reference' => $shipment?->awb_number ?: 'not available'];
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

    /** @return array<string, string> */
    private static function adminVariables(Order $order): array
    {
        return ['order_url' => route('admin.sales.orders.show', $order)] + self::variables($order);
    }
}
