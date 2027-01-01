<?php

namespace App\Services\Orders;

use App\Models\Setting;

/**
 * The shop's own rules for cancelling, returning and refunding (Settings → Order policies). Every customer-facing
 * switch is off until the owner decides. Nothing here is a policy chosen by the software.
 */
class OrderPolicies
{
    public const GROUP = 'order_policies';

    public const CANCEL_UNTIL = ['confirmed' => 'Only before the order is confirmed', 'packed' => 'Until the order is packed', 'shipped' => 'Until the order is shipped'];

    private const DEFAULTS = [
        'customer_cancellation' => '0', 'cancel_until' => 'confirmed', 'cancel_cod' => '1', 'cancel_prepaid' => '1', 'partial_cancellation' => '0',
        'customer_returns' => '0', 'refund_second_person' => '1', 'razorpay_refunds' => '0',
        'unpaid_release' => '1', 'unpaid_minutes' => '30',
    ];

    public function all(): array
    {
        $saved = Setting::cached(self::GROUP);
        $values = [];

        foreach (self::DEFAULTS as $key => $default) {
            $values[$key] = $saved['policy.'.$key] ?? $default;
        }

        return $values;
    }

    public function on(string $key): bool
    {
        return $this->all()[$key] === '1';
    }

    /** Order statuses in which a customer may still ask. */
    public function customerCancelStatuses(): array
    {
        return match ($this->all()['cancel_until']) {
            'shipped' => ['pending', 'confirmed', 'packed'],
            'packed' => ['pending', 'confirmed'],
            default => ['pending'],
        };
    }

    public function save(array $values): void
    {
        Setting::setMany(self::GROUP, collect(self::DEFAULTS)->keys()->mapWithKeys(fn ($key) => ['policy.'.$key => (string) ($values[$key] ?? '0')])->all());
        Setting::forget(self::GROUP);
    }
}
