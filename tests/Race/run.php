<?php

/**
 * Real races on MariaDB: separate PHP processes, started at the same instant, against one database.
 *
 *   php tests/Race/run.php [rounds=3] [scenario] [report.json]
 *
 * Needs an empty database whose name ends in _race (default cleann_race). It is wiped before every round.
 */

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/bootstrap.php';
$rounds = max(1, (int) ($argv[1] ?? 3));
$only = ($argv[2] ?? '') ?: null;
Artisan::call('migrate:fresh', ['--force' => true]);
Schema::create('outside_calls', function ($table) {
    $table->id();
    $table->string('name');
    $table->text('detail')->nullable();
});
$keep = ['migrations', 'permissions', 'roles', 'role_has_permissions'];
$tables = array_diff(array_map(fn ($row) => array_values((array) $row)[0], DB::select('show tables')), $keep);
$deadlocks = fn () => (int) (DB::select("show global status like 'Innodb_deadlocks'")[0]->Value ?? 0);
$scenarios = require __DIR__.'/scenarios.php';
$report = [];
$bad = 0;

if ($only && ! isset($scenarios[$only])) {
    fwrite(STDERR, "Unknown scenario \"{$only}\". Known: ".implode(', ', array_keys($scenarios))."\n");
    exit(1);
}

foreach ($scenarios as $name => [$title, $workers, $prepare, , $check]) {
    if ($only && $only !== $name) {
        continue;
    }

    $passed = 0;
    $row = ['scenario' => $title, 'workers' => $workers, 'rounds' => $rounds, 'accepted' => [], 'refused' => [], 'deadlocks' => 0, 'errors' => [], 'failed_checks' => [], 'checks' => []];

    for ($round = 1; $round <= $rounds; $round++) {
        DB::statement('set foreign_key_checks=0');
        array_map(fn ($table) => DB::table($table)->truncate(), $tables);
        DB::statement('set foreign_key_checks=1');
        cache()->flush();
        outside();
        $file = tempnam(sys_get_temp_dir(), 'race');
        file_put_contents($file, json_encode($prepare()));
        $before = $deadlocks();
        $start = microtime(true) + 1.2;
        $processes = [];

        for ($i = 0; $i < $workers; $i++) {
            $processes[] = [proc_open([PHP_BINARY, __DIR__.'/worker.php', $name, (string) $i, sprintf('%.6F', $start), $file], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes), $pipes];
        }

        $results = array_map(function ($process) {
            $out = stream_get_contents($process[1][1]);
            $err = stream_get_contents($process[1][2]);
            proc_close($process[0]);

            return json_decode($out, true) ?? ['ok' => false, 'value' => null, 'error' => 'CRASH', 'message' => mb_substr($out.$err, 0, 300)];
        }, $processes);
        cache()->flush();
        $checks = $check(json_decode(file_get_contents($file), true), $results);
        unlink($file);
        $row['accepted'][] = $accepted = count(array_filter($results, fn ($result) => $result['ok']));
        $row['refused'][] = $workers - $accepted;
        $row['deadlocks'] += $deadlocks() - $before;
        $row['checks'] = array_keys($checks);

        // A refusal is one of our own decisions. A database error or a crash is a defect even when the data is right.
        foreach ($results as $result) {
            if (in_array($result['error'] ?? '', ['CRASH', 'QueryException', 'DeadlockException', 'UniqueConstraintViolationException', 'TypeError', 'Error', 'LogicException', 'ErrorException'], true)) {
                $row['errors'][] = $result['error'].': '.$result['message'];
            }
        }

        if (in_array(false, $checks, true)) {
            $row['errors'][] = 'Refusals: '.implode(' | ', array_unique(array_filter(array_column($results, 'message'))));
        }

        $wrong = array_keys(array_filter($checks, fn ($good) => ! $good));
        $row['failed_checks'] = array_merge($row['failed_checks'], array_map(fn ($text) => "round $round: $text", $wrong));
        $passed += $wrong === [] ? 1 : 0;
    }

    $good = $passed === $rounds && $row['errors'] === [];
    $bad += $good ? 0 : 1;
    $row['passed'] = $good;
    $report[$name] = $row;
    printf("%s %-16s %-62s workers %d, accepted %s, deadlocks %d%s\n", $good ? 'PASS' : 'FAIL', $name, $title, $workers, implode('/', $row['accepted']), $row['deadlocks'], $good ? '' : "\n       ".implode("\n       ", array_unique([...$row['failed_checks'], ...$row['errors']])));
}

if (! empty($argv[3])) {
    file_put_contents($argv[3], json_encode(['database' => DB::selectOne('select version() v')->v, 'processors' => (int) shell_exec('nproc'), 'results' => $report], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

exit($bad ? 1 : 0);
