<?php

/** Boots the application against a throw-away MariaDB database. Refuses any database whose name does not end in _race. */

use App\Models\Setting;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

require __DIR__.'/../../vendor/autoload.php';

foreach (['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mariadb', 'DB_HOST' => '127.0.0.1', 'DB_DATABASE' => getenv('RACE_DB') ?: 'cleann_race', 'DB_USERNAME' => getenv('RACE_USER') ?: 'root', 'DB_PASSWORD' => getenv('RACE_PASSWORD') ?: '',
    'DB_URL' => '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'LOG_CHANNEL' => 'null', 'BCRYPT_ROUNDS' => '4'] as $key => $value) {
    putenv("$key=$value");
    $_ENV[$key] = $_SERVER[$key] = $value;
}

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_ends_with((string) DB::connection()->getDatabaseName(), '_race')) {
    fwrite(STDERR, "The race database must end in _race.\n");
    exit(1);
}

Http::preventStrayRequests();
Mail::fake();
config(['services.razorpay.key' => 'rzp_live_KEY', 'services.razorpay.secret' => 'secret', 'services.razorpay.webhook_secret' => 'hook',
    'nimbuspost.enabled' => true, 'nimbuspost.api_key' => 'npk_x', 'nimbuspost.api_secret' => 's', 'nimbuspost.warehouse_id' => 'W', 'nimbuspost.pickup_pincode' => '110059', 'nimbuspost.base_url' => 'https://api-v2.nimbuspost.com']);
Setting::forget('order_policies');

/** Fake outside services. Every call is counted in the database, because the workers are separate processes. */
function outside(array $answers = []): void
{
    $call = function (string $name, callable $answer) {
        return function ($request) use ($name, $answer) {
            DB::connection('outside')->table('outside_calls')->insert(['name' => $name, 'detail' => substr((string) $request->body(), 0, 200)]);
            usleep(random_int(5000, 40000)); // a real service takes time

            return $answer($request);
        };
    };
    config(['database.connections.outside' => config('database.connections.mariadb')]); // own connection: survives a rollback
    Http::swap(new Factory); // replaces earlier answers instead of adding to them
    Http::preventStrayRequests();
    Http::fake([
        '*/refund' => $call('razorpay.refund', $answers['refund'] ?? fn ($request) => Http::response(['id' => 'rfnd_'.$request['receipt'], 'amount' => $request['amount'], 'payment_id' => basename(dirname($request->url())), 'receipt' => $request['receipt'], 'status' => 'processed'])),
        '*/refunds*' => $call('razorpay.refunds', $answers['refunds'] ?? fn () => Http::response(['items' => []])),
        '*/v2/shipments/cancel' => $call('nimbus.cancel', $answers['cancel'] ?? fn () => Http::response(['success' => true, 'data' => ['order_status' => 'created']])),
        '*/v2/shipments/book' => $call('nimbus.book', $answers['book'] ?? fn () => Http::response(['success' => true, 'data' => ['awb' => 'AWB'.random_int(1, 1e9), 'order_status' => 'booked']])),
        '*/v2/orders' => $call('nimbus.order', $answers['order'] ?? fn () => Http::response(['success' => true, 'data' => ['order_id' => 'NP'.random_int(1, 1e9)]])),
        '*/v2/tracking/*' => $call('nimbus.track', $answers['track'] ?? fn () => Http::response(['success' => true, 'data' => ['orderStatus' => 'booked']])),
        '*/v2/serviceability' => Http::response(['success' => true, 'data' => ['available' => [['courier' => 'x']]]]),
        '*/v1/orders/*/payments' => $call('razorpay.payments', $answers['payments'] ?? fn () => Http::response(['items' => []])),
        '*/v1/orders' => $call('razorpay.order', fn ($request) => Http::response(['id' => 'order_'.random_int(1, 1e9), 'amount' => $request['amount'], 'currency' => 'INR'])),
    ]);
}
