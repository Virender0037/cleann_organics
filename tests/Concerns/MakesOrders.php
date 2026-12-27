<?php

namespace Tests\Concerns;

use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Orders\OrderPolicies;

/** Orders with real lines, stock and payments for the order lifecycle tests. */
trait MakesOrders
{
    protected function variant(int $stock = 10, float $price = 100, array $product = []): ProductVariant
    {
        static $n = 0;
        $n++;
        $category = Category::firstOrCreate(['slug' => 'c'], ['name' => 'C', 'status' => 'active']);
        $product = Product::create($product + ['name' => 'Product '.$n, 'slug' => 'product-'.$n, 'category_id' => $category->id, 'status' => 'active', 'is_returnable' => true, 'return_days' => 7]);

        return $product->variants()->create(['sku' => 'SKU-'.$n, 'single_price' => $price, 'single_quantity' => 1, 'stock_quantity' => $stock, 'low_stock_quantity' => 0, 'stock_status' => 'in_stock', 'status' => 'active', 'is_default' => true])->fresh();
    }

    /** @param list<array{0: ProductVariant, 1: int}> $lines */
    protected function orderOf(array $lines, array $with = [], float $discount = 0, float $shipping = 0): Order
    {
        static $n = 1000;
        $n++;
        $subtotal = array_sum(array_map(fn ($line) => $line[0]->single_price * $line[1], $lines));
        $method = $with['payment_method'] ?? 'bank_transfer';
        $paid = $with['paid'] ?? true;
        $payment = $with['payment'] ?? [];
        unset($with['paid'], $with['payment']);
        $order = Order::forceCreate($with + ['user_id' => User::factory()->create()->id, 'order_number' => 'ORD-'.$n, 'subtotal' => $subtotal, 'discount_amount' => $discount, 'shipping_amount' => $shipping,
            'tax_amount' => 0, 'grand_total' => $subtotal - $discount + $shipping, 'payment_method' => $method, 'payment_status' => $paid ? 'paid' : 'pending', 'order_status' => 'confirmed', 'confirmed_at' => now()]);

        foreach ($lines as [$variant, $quantity]) {
            $order->items()->create(['product_id' => $variant->product_id, 'product_variant_id' => $variant->id, 'product_name' => $variant->product->name, 'variant_sku' => $variant->sku, 'quantity' => $quantity, 'unit_price' => $variant->single_price, 'total_price' => $variant->single_price * $quantity, 'tax_amount' => 0]);
        }

        Payment::forceCreate($payment + ['order_id' => $order->id, 'payment_method' => $method, 'amount' => $order->grand_total, 'status' => $paid ? 'paid' : 'pending', 'paid_at' => $paid ? now() : null]);

        return $order->fresh(['items', 'payment']);
    }

    protected function razorpayOrder(float $amount = 500, string $mode = 'live', array $with = []): Order
    {
        config(['services.razorpay.key' => "rzp_{$mode}_KEY", 'services.razorpay.secret' => 'secret', 'services.razorpay.webhook_secret' => 'hook']);
        static $n = 0;
        $n++;

        return $this->orderOf([[$this->variant(10, $amount), 1]], $with + ['payment_method' => 'razorpay', 'payment' => ['gateway_mode' => $mode, 'gateway_order_id' => 'order_'.$n, 'gateway_payment_id' => 'pay_'.$n]]);
    }

    protected function shipmentFor(Order $order, string $status = Shipment::BOOKED): Shipment
    {
        config(['nimbuspost.enabled' => true, 'nimbuspost.api_key' => 'npk_test', 'nimbuspost.api_secret' => 's', 'nimbuspost.warehouse_id' => 'W', 'nimbuspost.pickup_pincode' => '110059', 'nimbuspost.base_url' => 'https://api-v2.nimbuspost.com']);

        return Shipment::create(['order_id' => $order->id, 'provider' => 'nimbuspost', 'active_order_id' => $order->id, 'status' => $status, 'payment_type' => 'prepaid', 'cod_amount' => 0, 'package_weight_grams' => 500, 'package_length_cm' => 10, 'package_width_cm' => 10, 'package_height_cm' => 10, 'awb_number' => 'AWB'.$order->id, 'provider_order_id' => 'NP'.$order->id, 'courier_name' => 'Courier', 'booked_at' => now()->subHour()]);
    }

    protected function policy(array $values): void
    {
        app(OrderPolicies::class)->save($values + app(OrderPolicies::class)->all());
        Setting::forget(OrderPolicies::GROUP);
    }

    protected function admin(string $name = 'Admin'): User
    {
        return User::factory()->create(['role' => 'superadmin', 'name' => $name]);
    }
}
