<?php

/**
 * What the workers do at the same moment. Each scenario: title, workers, prepare() → ids kept for the workers,
 * work(ids, worker) → any value, or an exception for "refused", and check(ids, results) → [expectation => bool].
 */

use App\Http\Controllers\Admin\ProductVariantController;
use App\Http\Controllers\Api\RazorpayWebhookController;
use App\Models\Address;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderCancellation;
use App\Models\Payment;
use App\Models\PaymentAudit;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Admin\Staff\StaffAccounts;
use App\Services\Inventory\StockService;
use App\Services\Orders\CancellationService;
use App\Services\Orders\RefundService;
use App\Services\Orders\ReturnService;
use App\Services\Orders\UnpaidOrders;
use App\Services\Payment\ManualUpiPaymentService;
use App\Services\Payment\RazorpayPaymentService;
use App\Services\Shipping\FulfilmentService;
use App\Services\Storefront\CartService;
use App\Services\Storefront\CheckoutService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesOrders;

require_once __DIR__.'/../Concerns/MakesOrders.php';

$make = new class
{
    use MakesOrders {
        variant as public;
        orderOf as public;
        razorpayOrder as public;
        shipmentFor as public;
        policy as public;
        admin as public;
    }

    public function shopper(int $variantId, int $quantity): array
    {
        $user = User::factory()->create();
        $address = Address::forceCreate(['user_id' => $user->id, 'type' => 'shipping', 'name' => 'A', 'phone' => '9999999999', 'address_line_1' => 'x', 'city' => 'Delhi', 'state' => 'Delhi', 'country' => 'India', 'pincode' => '110001', 'is_default' => true]);
        Cart::firstOrCreate(['user_id' => $user->id])->items()->create(['product_variant_id' => $variantId, 'product_id' => ProductVariant::find($variantId)->product_id, 'quantity' => $quantity, 'unit_price' => 100, 'total_price' => 100]);

        return [$user->id, $address->id];
    }
};

$checkout = function (int $user, int $address, string $method = 'cod', ?string $coupon = null) {
    Auth::loginUsingId($user);
    app()->forgetInstance(CartService::class);
    $service = app(CheckoutService::class);

    if ($coupon) {
        $service->applyCoupon($coupon);
    }

    $result = $service->placeOrder(Address::find($address), $method);

    return $result['success'] ? $result['order']->id : throw new RuntimeException($result['message']);
};
$ok = fn (array $results) => count(array_filter($results, fn ($result) => $result['ok']));
$stock = fn (int $id) => ProductVariant::find($id)->stock_quantity;
$balanced = fn (int $id) => (int) StockMovement::where('product_variant_id', $id)->sum('change') === ProductVariant::find($id)->stock_quantity;
$calls = fn (string $name) => DB::table('outside_calls')->where('name', $name)->count();
$webhook = function (string $event, array $payload) {
    $body = json_encode(['event' => $event, 'payload' => $payload]);
    $request = Request::create('/api/webhooks/razorpay', 'POST', [], [], [], ['HTTP_X-Razorpay-Signature' => hash_hmac('sha256', $body, 'hook'), 'CONTENT_TYPE' => 'application/json'], $body);
    app()->instance('request', $request);

    return app(RazorpayWebhookController::class)->handle($request)->getData(true)['message'];
};
$overdue = function (int $left = 9, int $units = 1) use ($make) {
    $order = $make->razorpayOrder(500, 'live', ['paid' => false, 'order_status' => 'pending', 'confirmed_at' => null, 'payment_expires_at' => now()->subMinute()]);
    $order->payment->update(['gateway_payment_id' => null]);
    app(StockService::class)->set($order->items->first()->product_variant_id, $left, 'adjustment');

    return ['o' => $order->id, 'v' => $order->items->first()->product_variant_id, 'g' => $order->payment->gateway_order_id];
};
$pays = fn (array $d, string $id = 'pay_A') => $webhook('payment.captured', ['payment' => ['entity' => ['id' => $id, 'order_id' => $d['g'], 'amount' => 50000, 'currency' => 'INR', 'status' => 'captured']]]);
$settles = fn (array $d) => app(UnpaidOrders::class)->settle(Order::find($d['o']));
$moves = fn (array $d, string $type) => StockMovement::where('order_id', $d['o'])->where('type', $type)->count();
$approved = function (Order $order, int $paise) use ($make) {
    $refunds = app(RefundService::class);

    return $refunds->approve($refunds->request($order->payment, $paise, 'manual', 'x', uniqid('', true)), $make->admin());
};

return [
    // ---------------------------------------------------------------- Unpaid online orders
    'expire' => ['The same unpaid order expires 8 times', 8,
        fn () => $overdue(),
        fn ($d) => $settles($d),
        fn ($d, $r) => ['released by 1' => count(array_filter($r, fn ($x) => $x['value'] === 'released')) === 1, 'stock back once' => $stock($d['v']) === 10 && $moves($d, 'expiry') === 1, 'history adds up' => $balanced($d['v'])]],
    'expire_capture' => ['The payment arrives while the order expires', 8,
        fn () => $overdue(),
        fn ($d, $i) => $i % 2 ? $settles($d) : $pays($d),
        fn ($d, $r) => ['paid and going on' => Payment::sole()->status === 'paid' && Order::find($d['o'])->order_status === 'confirmed', 'the unit is taken exactly once' => $stock($d['v']) === 9, 'released as often as taken again' => $moves($d, 'expiry') === $moves($d, 'sale'), 'no refund' => Refund::count() === 0, 'history adds up' => $balanced($d['v'])]],
    'expire_cancel' => ['Staff cancel an order while it expires', 8,
        fn () => $overdue() + ['c' => 0],
        function ($d, $i) use ($settles, $make) {
            if ($i % 2) {
                return $settles($d);
            }

            $service = app(CancellationService::class);

            return $service->approve($service->request(Order::find($d['o']), 'x', $admin = $make->admin(), true), $admin)->status;
        },
        fn ($d, $r) => ['cancelled' => Order::find($d['o'])->order_status === 'cancelled', 'stock back once' => $stock($d['v']) === 10 && $moves($d, 'expiry') + $moves($d, 'cancellation') === 1, 'history adds up' => $balanced($d['v'])]],
    'late_last_unit' => ['A late payment and 6 customers want the last unit', 8,
        function () use ($overdue, $settles, $make) {
            outside();
            $d = $overdue(0);
            $settles($d);

            return $d + ['u' => array_map(fn () => $make->shopper($d['v'], 1), range(1, 6))];
        },
        fn ($d, $i) => $i < 2 ? $pays($d) : $checkout(...$d['u'][$i - 2]),
        fn ($d, $r) => ['sold once' => $stock($d['v']) === 0 && Order::whereIn('order_status', ['confirmed', 'pending'])->count() === 1, 'money kept in order' => Payment::where('order_id', $d['o'])->value('status') === 'paid', 'goods or refund, never both' => (Order::find($d['o'])->order_status === 'confirmed') === (Refund::count() === 0), 'history adds up' => $balanced($d['v'])]],
    'expire_many' => ['4 orders with the same two products expire while 4 customers buy them (deadlock test)', 8,
        function () use ($make) {
            [$a, $b] = [$make->variant(50), $make->variant(50)];
            config(['services.razorpay.key' => 'rzp_live_KEY']);
            $orders = array_map(fn ($i) => $make->orderOf($i % 2 ? [[$a, 1], [$b, 1]] : [[$b, 1], [$a, 1]], ['payment_method' => 'razorpay', 'paid' => false, 'order_status' => 'pending', 'payment_expires_at' => now()->subMinute(), 'payment' => ['gateway_mode' => 'live', 'gateway_order_id' => 'order_m'.$i]])->id, range(0, 3));
            $users = array_map(function ($i) use ($make, $a, $b) {
                [$first, $second] = $i % 2 ? [$a, $b] : [$b, $a];
                $user = $make->shopper($first->id, 1);
                Cart::where('user_id', $user[0])->first()->items()->create(['product_variant_id' => $second->id, 'product_id' => $second->product_id, 'quantity' => 1, 'unit_price' => 100, 'total_price' => 100]);

                return $user;
            }, range(0, 3));

            return ['a' => $a->id, 'b' => $b->id, 'o' => $orders, 'u' => $users];
        },
        fn ($d, $i) => $i < 4 ? $settles(['o' => $d['o'][$i]]) : $checkout(...$d['u'][$i - 4]),
        fn ($d, $r) => ['all done' => $ok($r) === 8, 'all expired' => Order::whereNotNull('expired_at')->count() === 4, 'stock 50' => $stock($d['a']) === 50 && $stock($d['b']) === 50, 'history adds up' => $balanced($d['a']) && $balanced($d['b'])]],
    // ---------------------------------------------------------------- Checkout
    'last_units' => ['8 customers buy the last 3 units', 8,
        function () use ($make) {
            $variant = $make->variant(3);

            return ['v' => $variant->id, 'u' => array_map(fn () => $make->shopper($variant->id, 1), range(1, 8))];
        },
        fn ($d, $i) => $checkout(...$d['u'][$i]),
        fn ($d, $r) => ['3 orders' => $ok($r) === 3 && Order::count() === 3, 'stock 0' => $stock($d['v']) === 0, 'history adds up' => $balanced($d['v'])]],
    'same_cart' => ['The same customer sends the same cart 6 times', 6,
        function () use ($make) {
            $variant = $make->variant(50);

            return ['v' => $variant->id, 'u' => $make->shopper($variant->id, 2)];
        },
        fn ($d) => $checkout(...$d['u']),
        fn ($d, $r) => ['1 order' => Order::count() === 1, 'stock 48' => $stock($d['v']) === 48, '1 payment' => Payment::count() === 1]],
    'coupon' => ['8 customers use a coupon that is valid 2 times', 8,
        function () use ($make) {
            $variant = $make->variant(50, 600);
            Coupon::create(['code' => 'TWO', 'type' => 'fixed', 'value' => 50, 'usage_limit' => 2, 'used_count' => 0, 'status' => 'active', 'start_date' => now()->subDay(), 'end_date' => now()->addDay()]);

            return ['v' => $variant->id, 'u' => array_map(fn () => $make->shopper($variant->id, 1), range(1, 8))];
        },
        fn ($d, $i) => $checkout(...[...$d['u'][$i], 'cod', 'TWO']),
        fn ($d, $r) => ['used 2 times' => (int) Coupon::first()->used_count === 2, '2 orders with it' => Order::whereNotNull('coupon_id')->count() === 2, 'history adds up' => $balanced($d['v'])]],
    'opposite_carts' => ['8 customers, two products in opposite order (deadlock test)', 8,
        function () use ($make) {
            [$a, $b] = [$make->variant(100), $make->variant(100)];
            $users = [];
            for ($i = 0; $i < 8; $i++) {
                [$first, $second] = $i % 2 ? [$a, $b] : [$b, $a];
                $users[] = $user = $make->shopper($first->id, 1);
                Cart::where('user_id', $user[0])->first()->items()->create(['product_variant_id' => $second->id, 'product_id' => $second->product_id, 'quantity' => 1, 'unit_price' => 100, 'total_price' => 100]);
            }

            return ['a' => $a->id, 'b' => $b->id, 'u' => $users];
        },
        fn ($d, $i) => $checkout(...$d['u'][$i]),
        fn ($d, $r) => ['8 orders' => $ok($r) === 8, 'stock 92 and 92' => $stock($d['a']) === 92 && $stock($d['b']) === 92]],
    'checkout_adjust' => ['4 checkouts of 2 while 4 adjustments remove 2 from 10', 8,
        function () use ($make) {
            $variant = $make->variant(10);

            return ['v' => $variant->id, 'u' => array_map(fn () => $make->shopper($variant->id, 2), range(1, 8))];
        },
        fn ($d, $i) => $i % 2 ? $checkout(...$d['u'][$i]) : app(StockService::class)->change($d['v'], -2, 'adjustment')?->id,
        fn ($d, $r) => ['5 accepted' => $ok($r) === 5, 'stock 0' => $stock($d['v']) === 0, 'history adds up' => $balanced($d['v'])]],
    'checkout_count' => ['4 checkouts while 4 people type a new total (seen: 20)', 8,
        function () use ($make) {
            $variant = $make->variant(20);

            return ['v' => $variant->id, 'u' => array_map(fn () => $make->shopper($variant->id, 1), range(1, 8))];
        },
        fn ($d, $i) => $i % 2 ? $checkout(...$d['u'][$i]) : app(StockService::class)->set($d['v'], 50, 'variant_edit', [], 20)?->id,
        fn ($d, $r) => ['at most 1 new total' => StockMovement::where('type', 'variant_edit')->count() <= 1, '4 sales' => StockMovement::where('type', 'sale')->count() === 4, 'no sale lost' => $stock($d['v']) === (StockMovement::where('type', 'variant_edit')->exists() ? 46 : 16), 'history adds up' => $balanced($d['v'])]],
    'stock_removals' => ['8 removals of 3 from a stock of 10', 8,
        fn () => ['v' => $make->variant(10)->id],
        fn ($d) => app(StockService::class)->change($d['v'], -3, 'adjustment')->id,
        fn ($d, $r) => ['3 applied' => $ok($r) === 3, 'stock 1' => $stock($d['v']) === 1]],

    'import_checkout' => ['4 uploads of the same spreadsheet while 4 customers buy', 8,
        function () use ($make) {
            $variant = $make->variant(20);

            return ['v' => $variant->id, 'slug' => $variant->product->slug, 'a' => $make->admin()->id, 'u' => array_map(fn () => $make->shopper($variant->id, 1), range(1, 8))];
        },
        function ($d, $i) use ($checkout) {
            if ($i % 2) {
                return $checkout(...$d['u'][$i]);
            }
            file_put_contents($file = tempnam(sys_get_temp_dir(), 'imp'), "sku,product_slug,status,stock_status,enable_tiered_pricing,is_default,single_quantity,single_price,stock_quantity,variant_name\nNEW-1,{$d['slug']},active,in_stock,0,0,1,90,30,New\n");
            Auth::shouldUse('web');
            Auth::setUser(User::find($d['a']));
            $request = Request::create('/import', 'POST', [], [], ['file' => new UploadedFile($file, 'v.csv', 'text/csv', null, true)]);
            app()->call([app(ProductVariantController::class), 'import'], ['request' => $request]);

            return 'uploaded';
        },
        fn ($d, $r) => ['1 new variant' => ProductVariant::where('sku', 'NEW-1')->count() === 1, 'its stock recorded once' => (int) StockMovement::where('sku', 'NEW-1')->sum('change') === 30, '4 sales kept' => $stock($d['v']) === 16, 'history adds up' => $balanced($d['v'])]],

    // ---------------------------------------------------------------- Payments
    'capture' => ['4 webhooks and 4 browser callbacks for the same payment', 8,
        function () use ($make) {
            $order = $make->razorpayOrder(500, 'live', ['paid' => false, 'order_status' => 'pending']);

            return ['o' => $order->id, 'g' => $order->payment->gateway_order_id];
        },
        fn ($d, $i) => $i % 2
            ? $webhook($i % 4 === 1 ? 'payment.captured' : 'order.paid', ['payment' => ['entity' => ['id' => 'pay_A', 'order_id' => $d['g'], 'amount' => 50000, 'currency' => 'INR', 'status' => 'captured']]])
            : app(RazorpayPaymentService::class)->markCaptured(Order::find($d['o']), 'pay_A', $d['g'], 'sig', 50000, 'INR'),
        fn ($d, $r) => ['paid once' => Payment::sole()->status === 'paid' && Order::find($d['o'])->order_status === 'confirmed', 'no duplicate recorded' => empty(Payment::sole()->meta['duplicate_captures']), 'captured by 1' => count(array_filter($r, fn ($x) => $x['value'] === 'captured')) <= 1]],
    'two_payments' => ['Two different payments for one order, each reported 4 times', 8,
        function () use ($make) {
            $order = $make->razorpayOrder(500, 'live', ['paid' => false, 'order_status' => 'pending']);

            return ['o' => $order->id, 'g' => $order->payment->gateway_order_id];
        },
        fn ($d, $i) => app(RazorpayPaymentService::class)->markCaptured(Order::find($d['o']), $i % 2 ? 'pay_A' : 'pay_B', $d['g'], null, 50000, 'INR'),
        fn ($d, $r) => ['1 paid, 1 listed as extra' => Payment::sole()->status === 'paid' && count(Payment::sole()->meta['duplicate_captures'] ?? []) === 1]],
    'capture_cancel' => ['Payment arrives while the order is being cancelled', 6,
        function () use ($make) {
            $order = $make->razorpayOrder(500, 'live', ['paid' => false, 'order_status' => 'pending']);
            $order->payment->update(['gateway_payment_id' => null]);
            $request = app(CancellationService::class)->request($order, 'x', $make->admin(), true);

            return ['o' => $order->id, 'g' => $order->payment->gateway_order_id, 'c' => $request->id, 'a' => $make->admin()->id, 'v' => $order->items[0]->product_variant_id];
        },
        fn ($d, $i) => $i % 2 ? app(RazorpayPaymentService::class)->markCaptured(Order::find($d['o']), 'pay_A', $d['g'], null, 50000, 'INR') : app(CancellationService::class)->approve(OrderCancellation::find($d['c']), User::find($d['a']))->status,
        fn ($d, $r) => ['cancelled and paid' => Order::find($d['o'])->order_status === 'cancelled' && Payment::sole()->status === 'paid', '1 refund request of ₹500' => Refund::count() === 1 && Refund::sole()->amount_paise === 50000, 'stock back once' => $stock($d['v']) === 11]],
    'capture_mode' => ['Live capture while the shop is switched to other keys', 6,
        function () use ($make) {
            $order = $make->razorpayOrder(500, 'live', ['paid' => false, 'order_status' => 'pending']);

            return ['o' => $order->id, 'g' => $order->payment->gateway_order_id];
        },
        function ($d, $i) use ($webhook) {
            if ($i % 2) {
                config(['services.razorpay.key' => 'rzp_test_KEY']);
            }

            return $webhook('payment.captured', ['payment' => ['entity' => ['id' => 'pay_A', 'order_id' => $d['g'], 'amount' => 50000, 'currency' => 'INR']]]);
        },
        fn ($d, $r) => ['paid once, still a live payment' => Payment::sole()->status === 'paid' && Payment::sole()->gateway_mode === 'live']],
    'bank_verify' => ['6 people verify the same bank transfer', 6,
        fn () => ['p' => $make->orderOf([[$make->variant(5, 500), 1]], ['paid' => false, 'order_status' => 'pending'])->payment->id, 'a' => $make->admin()->id],
        fn ($d) => app(ManualUpiPaymentService::class)->verify(Payment::find($d['p']), 'ok', User::find($d['a'])),
        fn ($d, $r) => ['paid, verified once' => Payment::sole()->status === 'paid' && PaymentAudit::where('action', 'verified')->count() === 1]],

    'bank_reference' => ['6 people credit one bank reference to 6 different orders', 6,
        fn () => ['p' => array_map(fn () => $make->orderOf([[$make->variant(5, 500), 1]], ['paid' => false, 'order_status' => 'pending'])->payment->id, range(1, 6)), 'a' => $make->admin()->id],
        fn ($d, $i) => app(ManualUpiPaymentService::class)->verify(Payment::find($d['p'][$i]), null, User::find($d['a']), 'UTR 77') ?? 'credited',
        fn ($d, $r) => ['credited once' => Payment::where('status', 'paid')->count() === 1 && $ok($r) === 1, 'one order paid' => Order::where('payment_status', 'paid')->count() === 1]],

    // ---------------------------------------------------------------- Refunds
    'refund_requests' => ['8 refund requests of ₹300 on a ₹500 payment', 8,
        fn () => ['p' => $make->orderOf([[$make->variant(5, 500), 1]])->payment->id],
        fn ($d, $i) => app(RefundService::class)->request(Payment::find($d['p']), 30000, 'manual', 'x', 'k'.$i)->id,
        fn ($d, $r) => ['1 accepted' => $ok($r) === 1, '₹300 held' => (int) Refund::sum('amount_paise') === 30000]],
    'refund_same_key' => ['The same refund request 8 times', 8,
        fn () => ['p' => $make->orderOf([[$make->variant(5, 500), 1]])->payment->id],
        fn ($d) => app(RefundService::class)->request(Payment::find($d['p']), 30000, 'manual', 'x', 'same')->id,
        fn ($d, $r) => ['all get the same refund' => $ok($r) === 8 && count(array_unique(array_column($r, 'value'))) === 1 && Refund::count() === 1]],
    'refund_approve' => ['6 approvals of one refund', 6,
        fn () => ['r' => app(RefundService::class)->request($make->orderOf([[$make->variant(5, 500), 1]])->payment, 100, 'manual', 'x', 'k')->id, 'a' => $make->admin()->id],
        fn ($d) => app(RefundService::class)->approve(Refund::find($d['r']), User::find($d['a']))->status,
        fn ($d, $r) => ['1 approval' => $ok($r) === 1 && DB::table('refund_events')->where('event', 'approved')->count() === 1]],
    'refund_send' => ['6 people send the same refund to Razorpay', 6,
        function () use ($make, $approved) {
            $make->policy(['razorpay_refunds' => '1']);

            return ['r' => $approved($make->razorpayOrder(), 50000)->id, 'a' => $make->admin()->id];
        },
        fn ($d) => app(RefundService::class)->send(Refund::find($d['r']), User::find($d['a']))->status,
        fn ($d, $r) => ['Razorpay asked once' => $calls('razorpay.refund') === 1, 'processed' => Refund::sole()->status === 'processed', 'order refunded' => Order::sole()->payment_status === 'refunded']],
    'refund_webhook' => ['Refund sent while its webhook arrives 5 times and someone checks it', 7,
        function () use ($make, $approved) {
            $make->policy(['razorpay_refunds' => '1']);
            $refund = $approved($make->razorpayOrder(), 20000);

            return ['r' => $refund->id, 'n' => $refund->refund_number, 'g' => $refund->gateway_payment_id, 'a' => $make->admin()->id];
        },
        function ($d, $i) use ($webhook) {
            $entity = ['id' => 'rfnd_'.$d['n'], 'amount' => 20000, 'payment_id' => $d['g'], 'receipt' => $d['n'], 'status' => 'processed'];
            outside(['refunds' => fn () => Http::response(['items' => [$entity]])]);

            return match (true) {
                $i === 0 => app(RefundService::class)->send(Refund::find($d['r']), User::find($d['a']))->status,
                $i === 1 => usleep(20000) ?? app(RefundService::class)->check(Refund::find($d['r']), User::find($d['a']))->status,
                default => usleep(random_int(0, 40000)) ?? $webhook('refund.processed', ['refund' => ['entity' => $entity]]),
            };
        },
        fn ($d, $r) => ['processed once' => Refund::sole()->status === 'processed' && DB::table('refund_events')->where('event', 'processed')->count() === 1, 'asked at most once' => $calls('razorpay.refund') <= 1, 'partly refunded' => Order::sole()->payment_status === 'partially_refunded']],
    'refund_timeout' => ['Razorpay makes the refund, the answer is lost, 6 people try again', 6,
        function () use ($make, $approved) {
            $make->policy(['razorpay_refunds' => '1']);

            return ['r' => $approved($make->razorpayOrder(), 50000)->id, 'a' => $make->admin()->id];
        },
        function ($d) {
            outside(['refund' => fn () => throw new ConnectionException('timeout')]);

            return app(RefundService::class)->send(Refund::find($d['r']), User::find($d['a']))->status;
        },
        function ($d, $r) use ($calls) {
            $open = Refund::sole()->status === 'processing' && Refund::sole()->outcome_unknown;
            $entity = ['id' => 'rfnd_9', 'amount' => 50000, 'payment_id' => Refund::sole()->gateway_payment_id, 'receipt' => Refund::sole()->refund_number, 'status' => 'processed'];
            outside(['refunds' => fn () => Http::response(['items' => [$entity]])]);

            return ['asked once' => $calls('razorpay.refund') === 1, 'waiting, not failed' => $open, 'then settled by asking' => app(RefundService::class)->check(Refund::sole())->status === 'processed'];
        }],

    // ---------------------------------------------------------------- Orders and shipping
    'cancel_approve' => ['6 approvals of one cancellation', 6,
        function () use ($make) {
            $order = $make->orderOf([[$make->variant(5, 500), 2]]);

            return ['c' => app(CancellationService::class)->request($order, 'x', $make->admin(), true)->id, 'v' => $order->items[0]->product_variant_id, 'a' => $make->admin()->id];
        },
        fn ($d) => app(CancellationService::class)->approve(OrderCancellation::find($d['c']), User::find($d['a']))->status,
        fn ($d, $r) => ['1 applied' => $ok($r) === 1, 'stock back once' => $stock($d['v']) === 7, '1 refund request' => Refund::count() === 1]],
    'cancel_booking' => ['3 bookings of a courier against 3 approvals of a cancellation', 6,
        function () use ($make) {
            $order = $make->orderOf([[$make->variant(5, 500), 1]], ['shipping_name' => 'A', 'shipping_phone' => '9999999999', 'shipping_address_line_1' => 'x', 'shipping_city' => 'Delhi', 'shipping_state' => 'Delhi', 'shipping_country' => 'India', 'shipping_pincode' => '110001']);

            return ['o' => $order->id, 'c' => app(CancellationService::class)->request($order, 'x', $make->admin(), true)->id, 'v' => $order->items[0]->product_variant_id, 'a' => $make->admin()->id];
        },
        fn ($d, $i) => $i % 2 ? app(FulfilmentService::class)->createShipment(Order::find($d['o']), ['weight_grams' => 500, 'length_cm' => 10, 'width_cm' => 10, 'height_cm' => 10])->status : app(CancellationService::class)->approve(OrderCancellation::find($d['c']), User::find($d['a']))->status,
        function ($d, $r) use ($calls, $stock) {
            $live = Shipment::whereNotNull('active_order_id')->count();
            $cancelled = Order::sole()->order_status === 'cancelled';

            return ['never both cancelled and shipped' => ! ($cancelled && $live > 0), 'at most 1 booking' => $calls('nimbus.book') <= 1, 'stock matches' => $stock($d['v']) === ($cancelled ? 6 : 5), 'one of the two happened' => $cancelled || $live === 1];
        }],
    'double_booking' => ['6 bookings of the same order', 6,
        fn () => ['o' => $make->orderOf([[$make->variant(5, 500), 1]], ['shipping_name' => 'A', 'shipping_phone' => '9999999999', 'shipping_address_line_1' => 'x', 'shipping_city' => 'Delhi', 'shipping_state' => 'Delhi', 'shipping_country' => 'India', 'shipping_pincode' => '110001'])->id],
        fn ($d) => app(FulfilmentService::class)->createShipment(Order::find($d['o']), ['weight_grams' => 500, 'length_cm' => 10, 'width_cm' => 10, 'height_cm' => 10])->status,
        fn ($d, $r) => ['1 booking' => $ok($r) === 1 && $calls('nimbus.order') === 1 && $calls('nimbus.book') === 1 && Shipment::count() === 1]],
    'cancel_timeout' => ['The courier\'s answer is lost, 6 people check at once', 6,
        function () use ($make) {
            $order = $make->orderOf([[$make->variant(5, 500), 1]]);
            $make->shipmentFor($order);
            $request = app(CancellationService::class)->request($order, 'x', $make->admin(), true);
            outside(['cancel' => fn () => throw new ConnectionException('timeout')]);
            app(CancellationService::class)->approve($request, $make->admin());

            return ['c' => $request->id, 'v' => $order->items[0]->product_variant_id];
        },
        function ($d) {
            outside(['track' => fn () => Http::response(['success' => true, 'data' => ['orderStatus' => 'created']])]);

            return app(CancellationService::class)->recover(OrderCancellation::find($d['c']))->status;
        },
        fn ($d, $r) => ['cancelled, stock back once' => Order::sole()->order_status === 'cancelled' && $stock($d['v']) === 6, '1 refund request' => Refund::count() === 1, 'courier asked to cancel once' => $calls('nimbus.cancel') === 1]],
    'cancel_tracking' => ['Tracking updates while the shipment is being cancelled', 6,
        function () use ($make) {
            $order = $make->orderOf([[$make->variant(5, 500), 1]]);
            $shipment = $make->shipmentFor($order);

            return ['s' => $shipment->id, 'c' => app(CancellationService::class)->request($order, 'x', $make->admin(), true)->id, 'v' => $order->items[0]->product_variant_id, 'a' => $make->admin()->id];
        },
        fn ($d, $i) => $i === 0 ? app(CancellationService::class)->approve(OrderCancellation::find($d['c']), User::find($d['a']))->status : app(FulfilmentService::class)->refreshTracking(Shipment::find($d['s']))->status,
        fn ($d, $r) => ['order cancelled' => Order::sole()->order_status === 'cancelled', 'shipment stays cancelled' => Shipment::sole()->status === 'cancelled' && Shipment::sole()->active_order_id === null, 'stock back once' => $stock($d['v']) === 6]],
    'return_requests' => ['6 return requests for the last 2 units of a line', 6,
        fn () => ['o' => ($order = $make->orderOf([[$make->variant(5, 100), 2]], ['order_status' => 'delivered', 'delivered_at' => now()]))->id, 'i' => $order->items[0]->id, 'a' => $make->admin()->id],
        fn ($d) => app(ReturnService::class)->request(Order::find($d['o']), [$d['i'] => ['quantity' => 1]], 'x', [], ['staff' => User::find($d['a'])])->id,
        fn ($d, $r) => ['2 accepted' => $ok($r) === 2 && ReturnRequest::count() === 2]],
    'return_inspect' => ['6 people save the same inspection', 6,
        function () use ($make) {
            $order = $make->orderOf([[$make->variant(5, 100), 2]], ['order_status' => 'delivered', 'delivered_at' => now()]);
            $service = app(ReturnService::class);
            $admin = $make->admin();
            $return = $service->request($order, [$order->items[0]->id => ['quantity' => 2]], 'x', [], ['staff' => $admin]);
            $service->approve($return, $admin);
            $service->logistics($return, 'received', []);

            return ['r' => $return->id, 'i' => $return->items()->first()->id, 'v' => $order->items[0]->product_variant_id, 'a' => $admin->id];
        },
        fn ($d) => app(ReturnService::class)->inspect(ReturnRequest::find($d['r']), User::find($d['a']), [$d['i'] => ['accepted' => 2, 'restock' => 2]], null)->status,
        fn ($d, $r) => ['1 inspection' => $ok($r) === 1, 'stock back once' => $stock($d['v']) === 7]],

    // ---------------------------------------------------------------- Staff
    'last_super_admin' => ['4 Super Admins suspend each other in a circle', 4,
        fn () => ['a' => array_map(fn ($i) => $make->admin('S'.$i)->id, range(0, 3))],
        fn ($d, $i) => app(StaffAccounts::class)->suspend(User::find($d['a'][$i]), User::find($d['a'][($i + 1) % 4])),
        fn ($d, $r) => ['at least 1 stays' => User::where('role', 'superadmin')->where('status', 'active')->count() >= 1]],
];
