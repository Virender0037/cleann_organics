<?php

namespace App\Services\Reports;

use App\Models\Order;
use App\Models\PaymentAudit;
use App\Services\Finance\OrderMoney;
use App\Support\Money;

class CodReport extends Report
{
    public string $title = 'Cash on Delivery';

    public string $subtitle = 'Cash recorded as received and cash still to collect';

    public string $note = 'Cash counts as collected only after a staff member records it on the payment page. A delivered order without that record is still to collect. Cancelled orders are left out unless cash was recorded.';

    public function selects(): array
    {
        return [
            'state' => ['Cash', ['collected' => 'Collected', 'delivered' => 'Delivered, not recorded', 'open' => 'Not delivered yet']],
            'dates' => ['Dates are', ['order' => 'When ordered', 'cash' => 'When cash was recorded']],
        ];
    }

    public function query()
    {
        return $this->base()->with(['user:id,name,email', 'payment.audits'])->orderByDesc('orders.id');
    }

    private function base()
    {
        $received = [...Order::MONEY_RECEIVED, 'refunded'];
        $query = Order::query()->where('orders.payment_method', 'cod')->where(fn ($query) => $query->where('order_status', '<>', 'cancelled')->orWhereIn('payment_status', $received))
            ->when($this->filter('state') === 'collected', fn ($query) => $query->whereIn('payment_status', $received))
            ->when($this->filter('state') === 'delivered', fn ($query) => $query->where('payment_status', 'pending')->where('order_status', 'delivered'))
            ->when($this->filter('state') === 'open', fn ($query) => $query->where('payment_status', 'pending')->where('order_status', '<>', 'delivered'))
            ->when($this->filter('search'), fn ($query, $search) => $query->where(fn ($query) => $query->where('order_number', 'like', $this->like($search))
                ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $this->like($search))->orWhere('email', 'like', $this->like($search)))));

        return $this->filter('dates') === 'cash' ? $query->whereHas('payment', fn ($payment) => $this->between($payment->where('status', 'paid'), 'payments.paid_at')) : $this->between($query, 'orders.created_at');
    }

    public function columns(): array
    {
        $cash = fn (Order $o) => $o->payment?->audits->firstWhere('action', PaymentAudit::CASH_RECEIVED);

        return [
            'order_number' => ['Order', 'order', fn (Order $o) => $o],
            'customer' => ['Customer', 'text', fn (Order $o) => $o->user?->name],
            'ordered' => ['Ordered', 'date', fn (Order $o) => $o->created_at],
            'order_status' => ['Order status', 'status', fn (Order $o) => $o->order_status],
            'amount' => ['Order total', 'money', fn (Order $o) => Money::paise($o->grand_total)],
            'payment' => ['Payment', 'status', fn (Order $o) => $o->payment_status],
            'cash_recorded' => ['Cash recorded', 'date', fn (Order $o) => $o->payment?->status === 'paid' ? $o->payment->paid_at : null],
            'recorded_by' => ['By', 'text', fn (Order $o) => $cash($o)?->admin_name],
        ];
    }

    public function summary(): array
    {
        $row = OrderMoney::rows($this->base())->selectRaw("COALESCE(SUM(collected_paise), 0) as collected, COALESCE(SUM(refunded_paise), 0) as refunded,
            COALESCE(SUM(CASE WHEN payment_status = 'pending' AND order_status = 'delivered' THEN order_paise ELSE 0 END), 0) as delivered,
            COALESCE(SUM(CASE WHEN payment_status = 'pending' AND order_status NOT IN ('delivered', 'cancelled') THEN order_paise ELSE 0 END), 0) as open")->first();

        return [
            ['Cash collected', Money::show((int) $row->collected), 'Recorded by staff'],
            ['Paid back', Money::show((int) $row->refunded), 'Processed refunds of these orders'],
            ['Delivered, not recorded', Money::show((int) $row->delivered), 'Ask the courier for this cash'],
            ['Not delivered yet', Money::show((int) $row->open), 'Due on delivery'],
        ];
    }
}
