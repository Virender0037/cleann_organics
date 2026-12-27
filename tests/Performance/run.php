<?php

/**
 * Measures the pages that grow with the shop, on an invented data set in its own MariaDB database (name must contain
 * "_perf"). Never run it against a real shop.
 *
 *   DB_CONNECTION=mysql DB_DATABASE=cleann_perf php tests/Performance/run.php seed 10000 20000
 *   DB_CONNECTION=mysql DB_DATABASE=cleann_perf php tests/Performance/run.php measure [report.json]
 *
 * seed: products, orders (customers, refunds, stock movements and activity logs follow from these).
 */

use App\Http\Middleware\EnsureAdminSessionIsFresh;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! str_contains((string) config('database.connections.'.config('database.default').'.database'), '_perf')) {
    exit("Refused: the database name must contain _perf.\n");
}

[, $command] = $argv + [1 => 'measure'];

if ($command === 'seed') {
    [$products, $orders] = [(int) ($argv[2] ?? 1000), (int) ($argv[3] ?? 5000)];
    $customers = max(50, intdiv($orders, 3));
    mt_srand(1);
    Artisan::call('migrate:fresh', ['--force' => true]);
    DB::disableQueryLog();
    $now = now();
    $put = function (string $table, iterable $rows) {
        $batch = [];
        foreach ($rows as $row) {
            $batch[] = $row;
            if (count($batch) === 500) {
                DB::table($table)->insert($batch);
                $batch = [];
            }
        }
        $batch && DB::table($table)->insert($batch);
    };
    $stamp = fn ($at) => ['created_at' => $at, 'updated_at' => $at];
    $put('categories', (function () use ($stamp, $now) {
        for ($i = 1; $i <= 24; $i++) {
            yield ['id' => $i, 'name' => 'Category '.$i, 'slug' => 'category-'.$i, 'status' => 'active', 'sort_order' => $i] + $stamp($now);
        }
    })());
    $words = ['Bamboo', 'Copper', 'Neem', 'Cotton', 'Lemon', 'Rose', 'Coir', 'Steel', 'Travel', 'Kitchen', 'Bottle', 'Brush', 'Comb', 'Soap', 'Cleaner', 'Scrubber'];
    $put('products', (function () use ($products, $stamp, $now, $words) {
        for ($i = 1; $i <= $products; $i++) {
            $name = $words[$i % 16].' '.$words[intdiv($i, 3) % 16].' '.$words[intdiv($i, 7) % 16].' '.$i;
            yield ['id' => $i, 'name' => $name, 'slug' => 'product-'.$i, 'category_id' => 1 + $i % 24, 'status' => $i % 20 ? 'active' : 'inactive', 'short_description' => 'Short text about '.$name, 'description' => str_repeat('A longer text about this product. ', 12), 'is_featured' => $i % 40 === 0, 'is_best_seller' => $i % 50 === 0, 'is_latest' => $i % 30 === 0, 'is_returnable' => 1, 'return_days' => 7] + $stamp($now);
        }
    })());
    $put('product_variants', (function () use ($products, $stamp, $now) {
        for ($i = 1; $i <= $products * 3; $i++) {
            $p = 1 + intdiv($i - 1, 3);
            yield ['id' => $i, 'product_id' => $p, 'variant_name' => 'Size '.(1 + $i % 3), 'sku' => 'P'.$i, 'single_price' => 50 + ($p * 37) % 900 + 50 * ($i % 3), 'single_quantity' => 1, 'stock_quantity' => $i % 11 ? 500 : 0, 'low_stock_quantity' => 5, 'stock_status' => $i % 11 ? 'in_stock' : 'out_of_stock', 'status' => 'active', 'is_default' => $i % 3 === 1, 'sort_order' => $i % 3] + $stamp($now);
        }
    })());
    $put('product_variant_images', (function () use ($products, $stamp, $now) {
        for ($i = 1; $i <= $products * 3; $i++) {
            yield ['product_variant_id' => $i, 'image' => "products/none-$i.jpg", 'media_type' => 'image', 'is_primary' => 1, 'sort_order' => 0] + $stamp($now);
        }
    })());
    $put('users', (function () use ($customers, $stamp, $now) {
        for ($i = 1; $i <= $customers + 1; $i++) {
            yield ['id' => $i, 'name' => $i === 1 ? 'Owner' : 'Customer '.$i, 'email' => "u$i@example.test", 'password' => 'x', 'role' => $i === 1 ? 'superadmin' : 'customer', 'status' => 'active'] + $stamp($now->copy()->subMinutes($i));
        }
    })());
    $put('product_reviews', (function () use ($products, $customers, $stamp, $now) {
        for ($i = 1; $i <= $products * 2; $i++) {
            yield ['product_id' => 1 + $i % $products, 'user_id' => 2 + ($i + intdiv($i, $products) * 7) % $customers, 'rating' => 1 + $i % 5, 'review' => 'Fine', 'status' => $i % 4 ? 'approved' : 'pending'] + $stamp($now);
        }
    })());
    $rows = ['orders' => [], 'order_items' => [], 'payments' => [], 'refunds' => [], 'stock_movements' => [], 'activity_logs' => []];
    $flush = function () use (&$rows) {
        foreach ($rows as $table => $batch) {
            foreach (array_chunk($batch, 500) as $part) {
                DB::table($table)->insert($part);
            }
            $rows[$table] = [];
        }
    };
    for ($i = 1; $i <= $orders; $i++) {
        $at = $now->copy()->subMinutes((int) ($i * 525600 / $orders)); // spread over one year
        $method = ['razorpay', 'cod', 'bank_transfer'][$i % 3];
        $status = ['delivered', 'delivered', 'delivered', 'shipped', 'confirmed', 'pending', 'cancelled'][$i % 7];
        $paid = $status !== 'pending' && $status !== 'cancelled';
        $refund = $paid && $i % 12 === 0;
        $total = 0;
        for ($l = 0; $l < 1 + $i % 3; $l++) {
            $variant = 1 + ($i * 7 + $l * 13) % ($products * 3);
            $product = 1 + intdiv($variant - 1, 3);
            $price = 50 + ($product * 37) % 900;
            $total += $price;
            $rows['order_items'][] = ['order_id' => $i, 'product_id' => $product, 'product_variant_id' => $variant, 'product_name' => 'Product '.$product, 'variant_sku' => 'P'.$variant, 'quantity' => 1, 'unit_price' => $price, 'total_price' => $price, 'tax_amount' => 0] + $stamp($at);
            $rows['stock_movements'][] = ['product_id' => $product, 'product_variant_id' => $variant, 'sku' => 'P'.$variant, 'product_name' => 'Product '.$product, 'quantity_before' => 500, 'change' => -1, 'quantity_after' => 499, 'type' => 'sale', 'source' => 'storefront', 'order_id' => $i, 'actor_name' => 'Customer', 'created_at' => $at];
        }
        $rows['orders'][] = ['id' => $i, 'user_id' => 2 + $i % $customers, 'order_number' => 'ORD-'.$i, 'subtotal' => $total, 'grand_total' => $total, 'payment_method' => $method, 'payment_status' => $refund ? 'partially_refunded' : ($paid ? 'paid' : 'pending'), 'order_status' => $status, 'delivered_at' => $status === 'delivered' ? $at : null] + $stamp($at);
        $rows['payments'][] = ['id' => $i, 'order_id' => $i, 'payment_method' => $method, 'amount' => $total, 'status' => $paid ? 'paid' : 'pending', 'paid_at' => $paid ? $at : null, 'gateway_mode' => $method === 'razorpay' ? 'live' : null, 'gateway_order_id' => $method === 'razorpay' ? 'order_'.$i : null] + $stamp($at);
        if ($refund) {
            $rows['refunds'][] = ['refund_number' => 'R-'.$i, 'request_key' => 'r'.$i, 'order_id' => $i, 'payment_id' => $i, 'source' => 'manual', 'channel' => 'manual', 'amount_paise' => 1000, 'status' => Refund::PROCESSED, 'reason' => 'x', 'processed_at' => $at] + $stamp($at);
        }
        array_push($rows['activity_logs'], ...array_map(fn ($n) => ['module' => ['orders', 'payments', 'inventory'][$n], 'action' => 'updated', 'actor_name' => 'Owner', 'user_id' => 1, 'created_at' => $at], [0, 1, 2]));
        $i % 1000 === 0 && $flush();
    }
    $flush();
    DB::statement('ANALYZE TABLE '.implode(', ', array_keys($rows)).', products, product_variants, users');
    foreach (['products', 'product_variants', 'users', ...array_keys($rows)] as $table) {
        echo str_pad($table, 20), number_format(DB::table($table)->count()), "\n";
    }
    exit;
}

if ($command === 'one') { // one page in a process of its own, so memory is not mixed up
    [, , $who, $url] = $argv;
    config(['session.driver' => 'array', 'app.debug' => false]);
    // The sign-in clock lives in a session, which this process does not have.
    $app->bind(EnsureAdminSessionIsFresh::class, fn () => new class
    {
        public function handle($request, $next)
        {
            return $next($request);
        }
    });
    $kernel = $app->make(Kernel::class);
    $visit = function () use ($kernel, $who, $url, $app) {
        $app['auth']->forgetGuards();
        if ($who === 'admin') {
            $app['auth']->guard('admin')->setUser(User::findOrFail(1));
        } elseif ($who === 'customer') {
            $app['auth']->guard('web')->setUser(User::findOrFail(2));
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $start = hrtime(true);
        $response = $kernel->handle(Request::create($url));
        ob_start(fn () => '', 65536);
        $size = 0;
        if (method_exists($response, 'sendContent') && ! is_string($response->getContent())) {
            ob_end_clean();
            ob_start(function ($chunk) use (&$size) {
                $size += strlen($chunk);

                return '';
            }, 65536);
            $response->sendContent();
        } else {
            $size = strlen((string) $response->getContent());
        }
        ob_end_clean();

        return [$response->getStatusCode(), (hrtime(true) - $start) / 1e6, DB::getQueryLog(), $size];
    };
    $visit(); // views compiled, settings cached, as on a running shop
    [$status, $ms, $log, $size] = $visit();
    $slow = collect($log)->sortByDesc('time')->first();
    echo json_encode(['url' => $url, 'status' => $status, 'ms' => round($ms), 'queries' => count($log), 'query_ms' => round(array_sum(array_column($log, 'time'))), 'slowest_ms' => round($slow['time'] ?? 0), 'slowest' => substr($slow['query'] ?? '', 0, 160), 'memory_mb' => round(memory_get_peak_usage() / 1048576), 'kb' => round($size / 1024)]);
    exit;
}

$year = now()->subYear()->format('Y-m-d');
$pages = [
    ['guest', '/'], ['guest', '/shop'], ['guest', '/shop?sort=price-asc&page=3'], ['guest', '/shop?search=bamboo'], ['guest', '/category/category-3'], ['guest', '/products/product-1'], ['guest', '/search/suggest?q=copper'], ['guest', '/sitemap.xml'],
    ['customer', '/order-history'],
    ['admin', '/admin/dashboard'], ['admin', "/admin/dashboard?period=custom&from=$year&to=".now()->format('Y-m-d')], ['admin', '/admin/catalog/products'], ['admin', '/admin/inventory/stock-levels'], ['admin', '/admin/inventory/movements'], ['admin', '/admin/customers'], ['admin', '/admin/customers?page=30'], ['admin', '/admin/sales/orders'], ['admin', '/admin/sales/orders?search=ORD-77'], ['admin', '/admin/sales/refunds'], ['admin', '/admin/administration/activity-logs'], ['admin', '/admin/search?q=bamboo'],
    ['admin', "/admin/reports/sales?from=$year"], ['admin', "/admin/reports/collections?from=$year"], ['admin', "/admin/reports/reconciliation?from=$year"], ['admin', '/admin/reports/products'], ['admin', '/admin/reports/categories'], ['admin', '/admin/reports/customers'], ['admin', "/admin/reports/payments?from=$year"], ['admin', "/admin/reports/refunds?from=$year"], ['admin', "/admin/reports/cod-collections?from=$year"], ['admin', '/admin/cms/review'],
    ['admin', '/admin/reports/customers/export'], ['admin', "/admin/reports/payments/export?from=$year"], ['admin', '/admin/reports/products/export'], ['admin', '/admin/inventory/movements/export'],
];
$results = [];
printf("%-64s %6s %7s %8s %6s %7s\n", 'page', 'ms', 'queries', 'query ms', 'MB', 'KB');
foreach ($pages as [$who, $url]) {
    $result = json_decode((string) shell_exec(PHP_BINARY.' -d memory_limit=1G '.escapeshellarg(__FILE__).' one '.$who.' '.escapeshellarg($url).' 2>/dev/null'), true) ?? ['url' => $url, 'status' => 'crashed', 'ms' => 0, 'queries' => 0, 'query_ms' => 0, 'memory_mb' => 0, 'kb' => 0];
    $results[] = $result;
    printf("%-64s %6d %7d %8d %6d %7d%s\n", substr($url, 0, 64), $result['ms'], $result['queries'], $result['query_ms'], $result['memory_mb'], $result['kb'], $result['status'] === 200 ? '' : '  '.$result['status']);
}
if ($file = $argv[2] ?? null) {
    file_put_contents($file, json_encode(['php' => PHP_VERSION, 'database' => DB::selectOne('select version() as v')->v, 'products' => DB::table('products')->count(), 'orders' => DB::table('orders')->count(), 'results' => $results], JSON_PRETTY_PRINT));
}
