<?php

/**
 * Upgrades a database that looks like the shop at commit 016dbd3 and compares every old value before and after.
 *
 *   DB_CONNECTION=mysql DB_DATABASE=cleann_upgrade php tests/Upgrade/run.php [report.json]
 *
 * All records are invented. The database is emptied first, so its name must contain "_upgrade".
 */

use App\Models\IntegrationSetting;
use App\Models\User;
use App\Services\Auth\Google\GoogleSignInConfig;
use App\Services\Finance\Ledger;
use App\Services\Mail\MailConfig;
use App\Services\Orders\OrderPolicies;
use App\Services\Payment\RazorpayConfig;
use App\Services\Shipping\NimbusPostConfig;
use App\Support\AdminAccess;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_contains((string) config('database.connections.'.config('database.default').'.database'), '_upgrade')) {
    exit("Refused: the database name must contain _upgrade.\n");
}

config(['cache.default' => 'array']); // never the settings another database left in a shared cache

const FIRST_NEW = '2026_12_26_100000';
$files = array_map('basename', glob(database_path('migrations/*.php')));
$old = array_filter($files, fn ($file) => $file < FIRST_NEW);

Schema::dropAllTables();
Artisan::call('migrate', ['--force' => true, '--path' => array_map(fn ($file) => 'database/migrations/'.$file, array_values($old))]);
echo count($old).' old migrations, '.count($files) - count($old)." new\n";

// ---- Records as the old version wrote them, with the odd ones that a real shop collects ----
$t = '2026-09-14 19:05:00';
$stamp = ['created_at' => $t, 'updated_at' => $t];
$add = fn (string $table, array $row) => DB::table($table)->insertGetId($row + (Schema::hasColumn($table, 'updated_at') ? $stamp : []));
$owner = $add('users', ['name' => 'Owner', 'email' => 'owner@example.test', 'password' => Hash::make('old-password'), 'role' => 'superadmin', 'status' => 'active']);
$add('users', ['name' => 'Second owner', 'email' => 'second@example.test', 'password' => Hash::make('x'), 'role' => 'superadmin', 'status' => 'inactive']);
$people = [];
foreach (['Ünïcödé नाम', "O'Brien \"Quote\"", 'Google only', 'Inactive'] as $i => $name) {
    $people[] = $add('users', ['name' => $name, 'email' => "c$i@example.test", 'password' => Hash::make($i === 2 ? bin2hex(random_bytes(16)) : 'x'), 'role' => 'customer', 'status' => $i === 3 ? 'inactive' : 'active']);
}
$add('social_identities', array_intersect_key(['user_id' => $people[2], 'provider' => 'google', 'provider_id' => '1099', 'provider_user_id' => '1099', 'subject' => '1099', 'email' => 'c2@example.test', 'provider_email' => 'c2@example.test', 'linked_at' => $t], array_flip(Schema::getColumnListing('social_identities'))));
$category = $add('categories', ['name' => 'Care', 'slug' => 'Care-Products', 'status' => 'active']);
$variants = [];
foreach (['bottle', 'Old-Slug', 'gone'] as $i => $slug) {
    $product = $add('products', ['name' => 'Product '.$slug, 'slug' => $slug, 'category_id' => $category, 'status' => 'active', 'deleted_at' => $i === 2 ? $t : null]);
    foreach ([7, 0] as $stock) {
        $variants[] = $add('product_variants', ['product_id' => $product, 'sku' => $slug.$stock, 'single_price' => 199.99, 'single_quantity' => 1, 'stock_quantity' => $stock, 'low_stock_quantity' => 2, 'stock_status' => $stock ? 'in_stock' : 'out_of_stock', 'status' => 'active']);
    }
}
$orders = [ // method, payment status, order status, payment row
    ['cod', 'pending', 'delivered', ['status' => 'pending']],
    ['cod', 'paid', 'delivered', ['status' => 'paid', 'paid_at' => $t]],
    ['razorpay', 'paid', 'shipped', ['status' => 'paid', 'paid_at' => $t, 'gateway_order_id' => 'order_L', 'gateway_payment_id' => 'pay_L', 'transaction_id' => 'pay_L', 'gateway_mode' => 'live', 'meta' => json_encode(['duplicate_captures' => [['gateway_payment_id' => 'pay_TWICE', 'amount_paise' => 39998, 'currency' => 'INR', 'detected_at' => '2026-09-15T10:00:00+00:00', 'status' => 'refund_review']]])]],
    ['razorpay', 'paid', 'confirmed', ['status' => 'paid', 'paid_at' => $t, 'gateway_order_id' => 'order_T', 'gateway_payment_id' => 'pay_T', 'gateway_mode' => 'test']],
    ['razorpay', 'failed', 'pending', ['status' => 'failed', 'gateway_order_id' => 'order_F', 'failure_reason' => 'Declined']],
    ['manual_upi', 'paid', 'delivered', ['status' => 'paid', 'paid_at' => $t, 'upi_reference' => 'UPI1', 'transaction_id' => 'UPI1', 'proof_path' => 'payment-proofs/a.png']],
    ['manual_upi', 'pending', 'pending', ['status' => 'rejected', 'upi_reference' => 'UPI2']],
    ['upi', 'refunded', 'cancelled', ['status' => 'refunded', 'paid_at' => $t, 'refunded_at' => '2026-09-20 08:00:00']],
    ['bank_transfer', 'paid', 'cancelled', ['status' => 'paid', 'paid_at' => $t]],
];
$ids = [];
foreach ($orders as $i => [$method, $paymentStatus, $orderStatus, $payment]) {
    $ids[] = $order = $add('orders', ['user_id' => $people[$i % 4], 'order_number' => 'ORD-2026-'.(100 + $i), 'subtotal' => 399.98, 'discount_amount' => $i % 2 ? 40.01 : 0, 'grand_total' => $i % 2 ? 359.97 : 399.98, 'payment_method' => $method, 'payment_status' => $paymentStatus, 'order_status' => $orderStatus, 'notes' => $i === 0 ? 'Ring twice — दो बार' : null]);
    $add('order_items', ['order_id' => $order, 'product_id' => 1, 'product_variant_id' => $variants[0], 'product_name' => 'Product bottle', 'variant_sku' => 'bottle7', 'quantity' => 2, 'unit_price' => 199.99, 'total_price' => 399.98]);
    $add('payments', $payment + ['order_id' => $order, 'payment_method' => $method, 'amount' => $i % 2 ? 359.97 : 399.98]);
}
$add('shipments', ['order_id' => $ids[2], 'provider' => 'nimbuspost', 'active_order_id' => $ids[2], 'status' => 'in_transit', 'payment_type' => 'prepaid', 'cod_amount' => 0, 'package_weight_grams' => 500, 'package_length_cm' => 10, 'package_width_cm' => 10, 'package_height_cm' => 10, 'awb_number' => 'AWB-OLD', 'provider_order_id' => 'NP-OLD', 'courier_name' => 'Courier', 'booked_at' => $t]);
foreach (['requested', 'approved', 'rejected', 'received', 'refunded'] as $i => $status) {
    $return = $add('returns', ['order_id' => $ids[$i], 'user_id' => $people[$i % 4], 'return_number' => 'RET-'.$i, 'reason' => 'Leaks', 'status' => $status, 'refund_amount' => $status === 'refunded' ? 100 : 0]);
    $add('return_items', ['return_id' => $return, 'order_item_id' => $i + 1, 'quantity' => 1]);
}
foreach (['general' => ['site_name' => 'CleannOrganics', 'company_phone' => '+91 90000 00000'], 'email' => ['mail_host' => 'smtp.example.test'], 'shipping' => ['free_shipping_threshold' => '499']] as $group => $values) {
    foreach ($values as $key => $value) {
        $add('settings', array_intersect_key(['group' => $group, 'key' => $key, 'value' => $value], array_flip(Schema::getColumnListing('settings'))));
    }
}
// Working integrations, encrypted as the admin pages save them.
$add('payment_gateway_settings', ['gateway' => 'razorpay', 'enabled' => 1, 'mode' => 'live', 'test_key_id' => 'rzp_test_A', 'test_key_secret' => Crypt::encryptString('ts'), 'test_webhook_secret' => Crypt::encryptString('tw'), 'live_key_id' => 'rzp_live_A', 'live_key_secret' => Crypt::encryptString('ls'), 'live_webhook_secret' => Crypt::encryptString('lw'), 'live_previous_key_id' => 'rzp_live_OLD', 'live_previous_key_secret' => Crypt::encryptString('los'), 'revision' => 7]);
$add('auth_provider_settings', ['provider' => 'google', 'enabled' => 1, 'access_mode' => 'testers', 'tester_emails' => json_encode(['tester@example.test']), 'client_id' => '1-a.apps.googleusercontent.com', 'client_secret' => Crypt::encryptString('gs'), 'verification_status' => 'verified', 'revision' => 3]);
$add('pages', ['title' => 'Our Story', 'slug' => 'our-story', 'content' => 'CleannOrganics text', 'status' => 'active']);
if (Schema::hasTable('payment_audits')) {
    DB::table('payment_audits')->insert(['payment_id' => 2, 'user_id' => $owner, 'admin_name' => 'Owner', 'action' => 'cash_received', 'amount' => 359.97, 'once_key' => 'cash_received:2', 'created_at' => $t]);
}

// ---- Every value of every old table, then the upgrade, then the same again ----
$tables = array_values(array_filter(Schema::getTableListing(Schema::getCurrentSchemaListing(), false), fn ($table) => $table !== 'migrations'));
$columns = array_combine($tables, array_map(fn ($table) => Schema::getColumnListing($table), $tables));
$read = fn () => array_combine($tables, array_map(function ($table) use ($columns) {
    $rows = DB::table($table)->select($columns[$table])->get()->map(fn ($row) => (array) $row)->all();
    $key = isset($rows[0]['id']) ? 'id' : null;

    return $key ? array_column($rows, null, 'id') : $rows;
}, $tables));
$before = $read();
$start = microtime(true);
Artisan::call('migrate', ['--force' => true]);
$seconds = round(microtime(true) - $start, 2);
$after = $read();

$values = $rows = 0;
$changes = [];
foreach ($before as $table => $list) {
    foreach ($list as $id => $row) {
        $rows++;
        foreach ($row as $column => $value) {
            $values++;
            $now = $after[$table][$id][$column] ?? null;
            if ($now !== $value) {
                $changes[] = "$table #$id $column: ".json_encode($value, JSON_UNESCAPED_UNICODE).' → '.json_encode($now, JSON_UNESCAPED_UNICODE);
            }
        }
    }
}
echo "$rows old rows with $values values compared, upgrade took $seconds s\nChanged values: ".count($changes)."\n  ".implode("\n  ", $changes)."\n";

$ledger = Ledger::totals();
$checks = [
    'every old value is the same, apart from the shop name' => array_filter($changes, fn ($change) => ! str_starts_with($change, 'settings #1 ')) === [],
    'the owner still signs in and may do everything' => Hash::check('old-password', User::find($owner)->password) && AdminAccess::allows('refunds.approve', User::find($owner)),
    'nobody received staff rights' => User::where('role', 'staff')->count() === 0 && DB::table('model_has_roles')->count() === 0,
    'the Google account is still linked' => DB::table('social_identities')->where('user_id', $people[2])->count() === 1,
    'Razorpay: live mode, both key pairs, webhook and previous keys still work' => ($live = app(RazorpayConfig::class)->credentials('live')) && app(RazorpayConfig::class)->mode() === 'live' && app(RazorpayConfig::class)->isEnabled() && [$live->keyId, $live->keySecret, $live->webhookSecret, $live->previousKeyId, app(RazorpayConfig::class)->credentials('test')->keySecret] === ['rzp_live_A', 'ls', 'lw', 'rzp_live_OLD', 'ts'],
    'Google: on for testers only, id and secret readable' => app(GoogleSignInConfig::class)->isEnabled() && ! app(GoogleSignInConfig::class)->isOpenToEveryone() && app(GoogleSignInConfig::class)->clientSecret() === 'gs',
    'NimbusPost and mail still use .env' => IntegrationSetting::count() === 0 && app(MailConfig::class)->source() === 'environment' && app(NimbusPostConfig::class)->enabled() === (bool) config('nimbuspost.enabled'),
    'one opening balance per variant, equal to its stock' => DB::table('stock_movements')->count() === count($variants) && (int) DB::table('stock_movements')->sum('quantity_after') === (int) DB::table('product_variants')->sum('stock_quantity'),
    'the second payment is now a record' => (int) DB::table('duplicate_payments')->where('gateway_payment_id', 'pay_TWICE')->value('amount_paise') === 39998,
    // cod 359.97 + razorpay live 399.98 + manual upi 359.97 + upi 359.97 + bank 399.98; upi refunded; second payment 399.98
    'collections add up by hand' => $ledger['collections'] === 35997 + 39998 + 35997 + 35997 + 39998 && $ledger['refunds'] === 35997 && $ledger['duplicates'] === 39998,
    'no refund record was invented' => DB::table('refunds')->count() === 0,
    'customer cancellation and returns are off' => ! app(OrderPolicies::class)->on('customer_cancellation') && ! app(OrderPolicies::class)->on('customer_returns') && ! app(OrderPolicies::class)->on('partial_cancellation'),
    'running the upgrade again does nothing' => (function () {
        Artisan::call('migrate', ['--force' => true]);

        return str_contains(Artisan::output(), 'Nothing to migrate');
    })(),
];
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS ' : 'FAIL ').$name."\n";
}
if ($file = $argv[1] ?? null) {
    file_put_contents($file, json_encode(['database' => DB::selectOne(DB::getDriverName() === 'sqlite' ? 'select sqlite_version() as v' : 'select version() as v')->v, 'rows' => $rows, 'values' => $values, 'changed' => $changes, 'seconds' => $seconds, 'checks' => $checks], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}
exit(in_array(false, $checks, true) ? 1 : 0);
