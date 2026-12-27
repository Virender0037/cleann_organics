<?php

namespace App\Observers;

use App\Models\OrderCancellation;
use App\Models\Refund;
use App\Models\ReturnRequest;
use App\Services\Notifications\Notifier;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * Tells customers and admins about cancellations, returns and refunds, from the saved status itself. A repeated webhook
 * changes no status, so it announces nothing. Test Mode refunds are never announced: no money moves.
 */
class LifecycleNotificationObserver
{
    public function __construct(private Notifier $notifier) {}

    public function created(Model $model): void
    {
        $this->announce($model);
    }

    public function updated(Model $model): void
    {
        if ($model->wasChanged('status') || ($model instanceof OrderCancellation && $model->wasChanged('courier_state'))) {
            $this->announce($model);
        }
    }

    private function announce(Model $model): void
    {
        $order = $model->order;

        if (! $order || ($model instanceof Refund && $model->is_test)) {
            return;
        }

        $base = OrderNotificationObserver::variables($order);
        $customer = fn (string $type, array $with = [], string $moment = '') => $this->notifier->customer($type, $order->user?->email, $model, $with + $base, $moment);
        $admins = fn (string $type, array $with, string $moment = '') => $this->notifier->admins($type, $model, $with + $base, $moment);

        if ($model instanceof OrderCancellation) {
            $reason = ['reason' => $model->reason];

            match (true) {
                $model->status === OrderCancellation::REQUESTED && $model->wasRecentlyCreated && $model->courier_state === null => [$customer('cancellation_requested', $reason), $admins('admin_cancellation_requested', $reason + ['order_url' => route('admin.sales.cancellations.show', $model)])],
                $model->status === OrderCancellation::APPROVED => $customer('cancellation_approved', $reason),
                $model->status === OrderCancellation::REJECTED => $customer('cancellation_rejected', ['reason' => $model->decision_note]),
                in_array($model->courier_state, ['refused', 'unknown'], true) => $admins('admin_shipment_cancel_failed', ['tracking_reference' => $model->shipment?->awb_number, 'order_url' => route('admin.sales.cancellations.show', $model)], $model->courier_state.':'.$model->courier_asked_at?->getTimestamp()),
                default => null,
            };
        } elseif ($model instanceof ReturnRequest) {
            $with = ['return_number' => $model->return_number, 'reason' => $model->reason];
            $admin = $with + ['order_url' => route('admin.sales.returns.show', $model)];

            match ($model->status) {
                'requested' => [$customer('return_requested', $with), $admins('admin_return_requested', $admin)],
                'approved' => $customer('return_approved', $with),
                'rejected' => $customer('return_rejected', ['reason' => $model->customer_message] + $with),
                'pickup_pending', 'picked_up', 'in_transit' => $customer('return_pickup', ['courier' => $model->courier_name ?: 'to be confirmed', 'tracking_reference' => $model->courier_reference ?: 'to be confirmed'] + $with, $model->status),
                'received' => [$customer('return_received', $with), $admins('admin_return_inspection', $admin)],
                'quality_inspection' => $customer('return_inspected', ['result' => $this->result($model)] + $with),
                default => null,
            };
        } elseif ($model instanceof Refund) {
            $with = ['refund_number' => $model->refund_number, 'refund_amount' => Money::show($model->amount_paise)];
            $admin = $with + ['order_url' => route('admin.sales.refunds.show', $model)];

            match ($model->status) {
                Refund::PENDING => [$customer('refund_requested', $with), $admins('admin_refund_approval', $admin)],
                Refund::PROCESSING => $customer('refund_initiated', $with),
                Refund::PROCESSED => $customer('refund_processed', $with),
                Refund::FAILED => [$customer('refund_failed', $with), $admins('admin_refund_failed', $admin, (string) $model->failed_at?->getTimestamp())],
                default => null,
            };
        }
    }

    private function result(ReturnRequest $return): string
    {
        $items = $return->items()->get();
        $accepted = (int) $items->sum('accepted_quantity');
        $not = (int) $items->sum('quantity') - $accepted;

        return $accepted.' '.($accepted === 1 ? 'item' : 'items').' accepted, '.$not.' not accepted';
    }
}
