<?php

namespace App\Services\Reports;

use App\Models\Order;
use App\Services\Finance\OrderMoney;
use App\Support\Money;

class CancelledOrdersReport extends Report
{
    public string $title = 'Cancelled orders';

    public string $subtitle = 'Orders that were cancelled completely, and what happened to their money';

    public string $note = 'Dates are the day the order was placed. "Still to pay back" is money received for a cancelled order that no processed refund has returned yet. Razorpay Test Mode orders are left out.';

    public function selects(): array
    {
        return ['money' => ['Money', ['unpaid' => 'Never paid', 'due' => 'Still to pay back', 'returned' => 'Paid back']]];
    }

    public function query()
    {
        return $this->base()->with(['user:id,name', 'payment', 'payment.refunds'])->orderByDesc('orders.id');
    }

    private function base()
    {
        $query = $this->between(Order::query()->genuine()->where('order_status', 'cancelled'), 'orders.created_at')
            ->when($this->filter('search'), fn ($query, $search) => $query->where(fn ($query) => $query->where('order_number', 'like', $this->like($search))
                ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $this->like($search))->orWhere('email', 'like', $this->like($search)))));

        return match ($this->filter('money')) {
            'unpaid' => $query->whereNotIn('payment_status', [...Order::MONEY_RECEIVED, 'refunded']),
            'due' => $query->whereIn('payment_status', Order::MONEY_RECEIVED),
            'returned' => $query->where('payment_status', 'refunded'),
            default => $query,
        };
    }

    public function columns(): array
    {
        return [
            'order_number' => ['Order', 'order', fn (Order $o) => $o],
            'customer' => ['Customer', 'text', fn (Order $o) => $o->user?->name],
            'ordered' => ['Ordered', 'date', fn (Order $o) => $o->created_at],
            'cancelled' => ['Cancelled', 'date', fn (Order $o) => $o->cancelled_at],
            'payment_method' => ['Payment method', 'text', fn (Order $o) => $o->paymentMethodLabel()],
            'payment' => ['Payment', 'status', fn (Order $o) => $o->payment_status],
            'amount' => ['Order total', 'money', fn (Order $o) => Money::paise($o->grand_total)],
        ];
    }

    public function summary(): array
    {
        $row = OrderMoney::rows($this->base())->selectRaw('COUNT(*) as orders, COALESCE(SUM(order_paise), 0) as value, COALESCE(SUM(CASE WHEN collected_paise = 0 THEN 1 ELSE 0 END), 0) as unpaid, COALESCE(SUM(refunded_paise), 0) as refunded, COALESCE(SUM(net_paise), 0) as due')->first();

        return [
            ['Cancelled orders', number_format((int) $row->orders), Money::show((int) $row->value).' in total'],
            ['Never paid', number_format((int) $row->unpaid), 'No money to return'],
            ['Paid back', Money::show((int) $row->refunded), 'Processed refunds'],
            ['Still to pay back', Money::show((int) $row->due), 'Received, not returned'],
        ];
    }
}
