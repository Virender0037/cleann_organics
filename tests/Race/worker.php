<?php

/** One of the simultaneous processes. Started by run.php: worker.php <scenario> <number> <start time> <data file> */

use Illuminate\Support\Facades\DB;

require __DIR__.'/bootstrap.php';
[, $name, $number, $start, $file] = $argv;
$scenario = (require __DIR__.'/scenarios.php')[$name];
$data = json_decode(file_get_contents($file), true);
outside();
request()->setLaravelSession(app('session')->driver()); // checkout keeps the coupon in the session
DB::select('select 1'); // connected before the start

while (microtime(true) < (float) $start) {
    usleep(50);
}

try {
    $value = $scenario[3]($data, (int) $number);
    $result = ['ok' => true, 'value' => is_scalar($value) ? $value : null];
} catch (Throwable $e) {
    $result = ['ok' => false, 'value' => null, 'error' => class_basename($e), 'message' => mb_substr($e->getMessage(), 0, 160)];
}

echo json_encode($result);
