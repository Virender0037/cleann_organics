<?php

namespace App\Services\Admin;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Models\User;
use App\Support\StoreTime;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every figure on the admin dashboard, read from stored orders only.
 *
 * - Razorpay Test Mode orders are never counted (Order::genuine()).
 * - A period selects orders by the day they were PLACED, in store time.
 * - Revenue means money recorded as received; a Cash on Delivery order counts
 *   once its cash is recorded.
 */
class DashboardMetrics
{
    public function __construct(private readonly DashboardPeriod $period) {}

    /** @return array<string, float|int> */
    public function sales(?DashboardPeriod $period = null): array
    {
        $row = $this->orders($period)->selectRaw("
            COUNT(*) as orders,
            COALESCE(SUM(CASE WHEN orders.order_status = 'cancelled' THEN 1 ELSE 0 END), 0) as cancelled,
            COALESCE(SUM(CASE WHEN orders.order_status <> 'cancelled' THEN orders.grand_total ELSE 0 END), 0) as placed_value,
            COALESCE(SUM(CASE WHEN orders.payment_status = 'paid' THEN 1 ELSE 0 END), 0) as paid_orders,
            COALESCE(SUM(CASE WHEN orders.payment_status = 'paid' THEN orders.grand_total ELSE 0 END), 0) as net_revenue,
            COALESCE(SUM(CASE WHEN orders.payment_status = 'refunded' THEN 1 ELSE 0 END), 0) as refunded_orders,
            COALESCE(SUM(CASE WHEN orders.payment_status = 'refunded' THEN orders.grand_total ELSE 0 END), 0) as refunded_value,
            COALESCE(SUM(CASE WHEN orders.payment_method = 'cod' AND orders.order_status <> 'cancelled' THEN 1 ELSE 0 END), 0) as cod_orders,
            COALESCE(SUM(CASE WHEN orders.payment_method = 'cod' AND orders.order_status <> 'cancelled' AND orders.payment_status = 'pending' THEN orders.grand_total ELSE 0 END), 0) as cod_due,
            COALESCE(SUM(CASE WHEN orders.payment_method = 'cod' AND orders.payment_status = 'paid' THEN orders.grand_total ELSE 0 END), 0) as cod_collected,
            COALESCE(SUM(CASE WHEN orders.payment_method <> 'cod' AND orders.order_status <> 'cancelled' AND orders.payment_status = 'pending' THEN 1 ELSE 0 END), 0) as awaiting_payment,
            COALESCE(SUM(CASE WHEN orders.payment_method <> 'cod' AND orders.order_status <> 'cancelled' AND orders.payment_status = 'pending' THEN orders.grand_total ELSE 0 END), 0) as awaiting_value
        ")->toBase()->first();

        $net = (float) $row->net_revenue;
        $paid = (int) $row->paid_orders;

        return [
            'orders' => (int) $row->orders,
            'cancelled' => (int) $row->cancelled,
            'placed_value' => (float) $row->placed_value,
            'paid_orders' => $paid,
            'net_revenue' => $net,
            'refunded_orders' => (int) $row->refunded_orders,
            'refunded_value' => (float) $row->refunded_value,
            'total_revenue' => $net + (float) $row->refunded_value,
            'average_order' => $paid > 0 ? round($net / $paid, 2) : 0.0,
            'cod_orders' => (int) $row->cod_orders,
            'cod_due' => (float) $row->cod_due,
            'cod_collected' => (float) $row->cod_collected,
            'awaiting_payment' => (int) $row->awaiting_payment,
            'awaiting_value' => (float) $row->awaiting_value,
        ];
    }

    /** @return array{new: int, returning: int} */
    public function customers(?DashboardPeriod $period = null): array
    {
        // A customer's first order that counts. Any later order makes them a returning customer.
        $firstOrders = Order::query()->genuine()
            ->where('orders.order_status', '<>', 'cancelled')
            ->selectRaw('MIN(orders.id)')
            ->groupBy('orders.user_id');

        return [
            'new' => User::where('role', 'customer')->whereBetween('created_at', ($period ?? $this->period)->range())->count(),
            'returning' => $this->orders($period)
                ->where('orders.order_status', '<>', 'cancelled')
                ->whereNotIn('orders.id', $firstOrders)
                ->distinct()
                ->count('orders.user_id'),
        ];
    }

    public function unitsSold(?DashboardPeriod $period = null): int
    {
        return (int) $this->items($period)->sum('order_items.quantity');
    }

    public function returnsRequested(): int
    {
        return ReturnRequest::whereBetween('created_at', $this->period->range())->count();
    }

    /** Razorpay Test Mode orders in the period: shown as excluded, never as sales. */
    public function testOrders(): int
    {
        return Order::query()
            ->whereBetween('orders.created_at', $this->period->range())
            ->whereHas('payment', fn (Builder $payment) => $payment->testMode())
            ->count();
    }

    /** Revenue, orders and new customers for every hour, day or month of the period. */
    public function timeline(): array
    {
        $format = $this->period->bucketFormat();
        $ordersBucket = StoreTime::sql('orders.created_at', $format);
        $usersBucket = StoreTime::sql('users.created_at', $format);

        $orders = $this->orders()
            ->selectRaw("$ordersBucket as bucket, COUNT(*) as orders,
                COALESCE(SUM(CASE WHEN orders.payment_status = 'paid' THEN orders.grand_total ELSE 0 END), 0) as revenue")
            ->groupByRaw($ordersBucket)
            ->toBase()->get()->keyBy('bucket');

        $customers = User::where('role', 'customer')
            ->whereBetween('users.created_at', $this->period->range())
            ->selectRaw("$usersBucket as bucket, COUNT(*) as customers")
            ->groupByRaw($usersBucket)
            ->toBase()->pluck('customers', 'bucket');

        return collect($this->period->buckets())->map(fn (array $bucket, string $key) => $bucket + [
            'revenue' => (float) ($orders[$key]->revenue ?? 0),
            'orders' => (int) ($orders[$key]->orders ?? 0),
            'customers' => (int) ($customers[$key] ?? 0),
        ])->values()->all();
    }

    public function byPaymentMethod(): array
    {
        return $this->orders()
            ->selectRaw("orders.payment_method as name, COUNT(*) as orders,
                COALESCE(SUM(CASE WHEN orders.payment_status = 'paid' THEN orders.grand_total ELSE 0 END), 0) as revenue")
            ->groupBy('orders.payment_method')
            ->orderByDesc('orders')
            ->toBase()->get()
            ->map(fn ($row) => [
                'label' => (new Order(['payment_method' => $row->name]))->paymentMethodLabel(),
                'value' => (int) $row->orders,
                'note' => '₹'.number_format((float) $row->revenue, 2).' received',
                'url' => route('admin.sales.orders.index', ['payment_method' => $row->name]),
            ])->all();
    }

    public function byOrderStatus(): array
    {
        $counts = $this->orders()
            ->selectRaw('orders.order_status as name, COUNT(*) as orders')
            ->groupBy('orders.order_status')
            ->toBase()->pluck('orders', 'name');

        return collect(Order::STATUSES)->map(fn (string $status) => [
            'label' => ucfirst($status),
            'value' => (int) ($counts[$status] ?? 0),
            'url' => route('admin.sales.orders.index', ['order_status' => $status]),
        ])->all();
    }

    /** Shipments created in the period, by their current status. Empty until something is really booked. */
    public function byShipmentStatus(): array
    {
        return Shipment::query()
            ->whereBetween('created_at', $this->period->range())
            ->selectRaw('status as name, COUNT(*) as shipments')
            ->groupBy('status')
            ->orderByDesc('shipments')
            ->toBase()->get()
            ->map(fn ($row) => [
                'label' => Shipment::statusLabel($row->name),
                'value' => (int) $row->shipments,
                'url' => route('admin.sales.orders.index', ['shipping_status' => $row->name]),
            ])->all();
    }

    public function topProducts(int $limit = 6): array
    {
        return $this->items()
            ->selectRaw('order_items.product_id, MAX(order_items.product_name) as name, SUM(order_items.quantity) as units, SUM(order_items.total_price) as sales')
            ->groupBy('order_items.product_id', 'order_items.product_name')
            ->orderByDesc('units')->orderByDesc('sales')
            ->limit($limit)
            ->toBase()->get()
            ->map(fn ($row) => [
                'label' => $row->name,
                'value' => (int) $row->units,
                'note' => '₹'.number_format((float) $row->sales, 2),
                'url' => $row->product_id ? route('admin.catalog.products.edit', $row->product_id) : null,
            ])->all();
    }

    public function byCategory(int $limit = 6): array
    {
        $rows = $this->items()
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->selectRaw('categories.id as category_id, categories.name as name, SUM(order_items.total_price) as sales, SUM(order_items.quantity) as units')
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('sales')
            ->toBase()->get();

        $shown = $rows->take($limit)->map(fn ($row) => [
            'label' => $row->name ?? 'No category',
            'value' => (float) $row->sales,
            'display' => '₹'.number_format((float) $row->sales, 2),
            'note' => $row->units.' '.((int) $row->units === 1 ? 'unit' : 'units'),
        ]);

        $rest = $rows->slice($limit);

        if ($rest->isNotEmpty()) {
            $shown->push([
                'label' => 'Other categories',
                'value' => (float) $rest->sum('sales'),
                'display' => '₹'.number_format((float) $rest->sum('sales'), 2),
                'note' => $rest->sum('units').' units',
            ]);
        }

        return $shown->all();
    }

    /** Work waiting right now, whatever the selected period. */
    public function openWork(): array
    {
        $shipments = Shipment::whereNotNull('active_order_id')
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')
            ->toBase()->pluck('total', 'status');

        return [
            'to_confirm' => Order::query()->genuine()->where('order_status', 'pending')->count(),
            'to_ship' => Order::query()->genuine()->whereIn('order_status', ['confirmed', 'packed'])->count(),
            'shipments_pending' => (int) collect([Shipment::CREATING, Shipment::CREATION_UNCONFIRMED, Shipment::BOOKED, Shipment::PENDING_PICKUP])->sum(fn ($status) => $shipments[$status] ?? 0),
            'shipments_moving' => (int) collect([Shipment::IN_TRANSIT, Shipment::OUT_FOR_DELIVERY, Shipment::EXCEPTION])->sum(fn ($status) => $shipments[$status] ?? 0),
            'shipments_delivered' => Shipment::where('status', Shipment::DELIVERED)->count(),
            'low_stock' => self::lowStock()->count(),
            'out_of_stock' => self::outOfStock()->count(),
        ];
    }

    public static function lowStock(): Builder
    {
        return ProductVariant::query()
            ->where('stock_quantity', '>', 0)
            ->whereColumn('stock_quantity', '<=', 'low_stock_quantity')
            ->where('stock_status', '!=', 'out_of_stock');
    }

    public static function outOfStock(): Builder
    {
        return ProductVariant::query()
            ->where(fn ($query) => $query->where('stock_quantity', 0)->orWhere('stock_status', 'out_of_stock'));
    }

    private function orders(?DashboardPeriod $period = null): Builder
    {
        return Order::query()->genuine()->whereBetween('orders.created_at', ($period ?? $this->period)->range());
    }

    /** Items of orders that count as sold: genuine and not cancelled. */
    private function items(?DashboardPeriod $period = null): Builder
    {
        return OrderItem::query()->whereIn(
            'order_items.order_id',
            $this->orders($period)->where('orders.order_status', '<>', 'cancelled')->select('orders.id'),
        );
    }
}
