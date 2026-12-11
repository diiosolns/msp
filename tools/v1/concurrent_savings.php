<?php

declare(strict_types=1);

/**
 * Concurrency worker for savings (Phase 7). Runs against a DISPOSABLE database only.
 *
 *   php tools/v1/concurrent_savings.php withdraw <db> <tenant> <user> <account> <amount> <start-at>
 *   php tools/v1/concurrent_savings.php complete <db> <tenant> <user> <settlement> <start-at>
 *   php tools/v1/concurrent_savings.php accrue   <db> <tenant> <user> <account> <through-date> <start-at>
 *
 * The fixture (savings accounts, settlements and users) is built by tests/Feature/V1/ConcurrentSavingsTest.php
 * in the same database through the screens. <db> must match msp_*test*; the worker switches the default connection to
 * it after boot and verifies DATABASE() before any write. Each worker waits until <start-at> (unix time, float) and
 * then calls the service exactly as the screen would:
 *   withdraw -> SavingsTransactionService::initiate (a teller keying a withdrawal)
 *   complete -> SettlementService::complete         (completing a posted deposit settlement)
 *   accrue   -> SavingsInterestService::accrue     (an interest run for the same day)
 * No credentials, documents or real money movements are involved.
 */

use App\Services\Savings\{SavingsInterestService, SavingsTransactionService};
use App\Services\Settlement\SettlementService;
use App\Support\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

[$script, $mode, $database] = array_pad($argv, 3, null);
if (!in_array($mode, ['withdraw', 'complete', 'accrue'], true) || !is_string($database) || !preg_match('/^msp_[a-z0-9_]*test[a-z0-9_]*$/', $database)) {
    fwrite(STDERR, "usage: withdraw|complete|accrue <msp_*test* database> ...\n");
    exit(2);
}

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['database.default' => 'mysql', 'database.connections.mysql.database' => $database]);
DB::purge('mysql');
DB::reconnect('mysql');
if (DB::selectOne('select database() as db')->db !== $database) {
    fwrite(STDERR, "refusing: connected to the wrong database\n");
    exit(2);
}

$tenant = (int) $argv[3];
$user = (int) $argv[4];
auth()->guard()->setUser(\App\Models\User::query()->findOrFail($user));
app(TenantContext::class)->set($tenant);
DB::selectOne('select 1'); // connection open before the barrier
$startAt = (float) end($argv);
while (microtime(true) < $startAt) usleep(200);
$started = microtime(true);
try {
    if ($mode === 'withdraw') {
        $t = app(SavingsTransactionService::class)->initiate((int) $argv[5], 'withdrawal', ['amount' => $argv[6], 'value_date' => now()->toDateString()]);
        $out = ['ok' => true, 'transaction_id' => $t->id];
    } elseif ($mode === 'accrue') {
        $r = app(SavingsInterestService::class)->accrue((int) $argv[5], $argv[6]);
        $out = ['ok' => true, 'created' => $r['created']];
    } else {
        $p = app(SettlementService::class)->complete((int) $argv[5]);
        $out = ['ok' => true, 'status' => $p->settlement_status];
    }
} catch (\Illuminate\Validation\ValidationException $e) {
    $out = ['ok' => false, 'error' => $e->errors()];
} catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
    $out = ['ok' => false, 'error' => $e->getStatusCode() . ' ' . $e->getMessage()];
} catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
    $out = ['ok' => false, 'error' => 'unique constraint: ' . $e->getMessage()];
}
echo json_encode($out + ['mode' => $mode, 'started' => $started, 'finished' => microtime(true)]);
