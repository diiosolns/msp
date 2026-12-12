<?php

declare(strict_types=1);

/*
 * Runtime GET probe: dispatches every runtime GET route in-process as each probe
 * user and records the HTTP status (and exception class for 500s).
 *
 * Usage (disposable, sanitised database ONLY):
 *   DB_DATABASE=msp_upgrade php tools/v1/runtime_probe.php tools/v1/probe_users.json [out.json]
 *
 * probe_users.json: [{"label":"Institution Owner","user_id":5,"tenant_id":5}, ...]
 * Optional "id_tenant_id" fills route ids from ANOTHER tenant (cross-tenant isolation probe).
 * Route parameters are filled with the lowest id of the bound model/table in the
 * probe user's tenant, or left unresolved (reported as "skipped_param").
 * Only GET routes are dispatched; nothing is submitted. GET handlers that write
 * (audit, sessions) only affect the disposable database.
 */

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$kernel = $app->make(HttpKernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$db = (string) config('database.connections.' . config('database.default') . '.database');
if (!preg_match('/^msp_[a-z0-9_]+$/', $db)) {
    fwrite(STDERR, "Refusing to probe database '{$db}': use a disposable msp_* database.\n");
    exit(1);
}

$users = json_decode((string) file_get_contents($argv[1] ?? ''), true, 512, JSON_THROW_ON_ERROR);
$target = $argv[2] ?? $root . '/docs/v1/runtime_probe.json';

// Parameter name -> table used to pick a tenant-local id.
$paramTables = [
    'client' => 'client_profiles', 'group' => 'client_groups', 'document' => 'client_documents',
    'guarantor' => 'client_guarantors', 'collateral' => 'client_collaterals', 'kin' => 'client_contacts',
    'application' => 'loan_applications', 'loan' => 'loan_accounts', 'account' => 'loan_accounts',
    'product' => 'loan_products', 'appraisal' => 'loan_appraisals', 'approval' => 'loan_approvals',
    'disbursement' => 'loan_disbursements', 'repayment' => 'loan_repayments', 'reschedule' => 'loan_reschedules',
    'collection' => 'loan_collection_cases', 'case' => 'loan_collection_cases', 'write_off' => 'loan_write_offs',
    'writeOff' => 'loan_write_offs', 'recovery' => 'loan_recoveries', 'penalty' => 'loan_penalties',
    'branch' => 'branch_offices', 'user' => 'sys_users', 'role' => 'sys_roles',
    'journal' => 'acc_journal_entries', 'cashbox' => 'acc_cashboxes', 'expense' => 'acc_expenses',
    'vendor' => 'acc_vendors', 'bank_account' => 'acc_bank_accounts', 'reconciliation' => 'acc_bank_reconciliations',
    'tenant' => 'tenant_institutions', 'plan' => 'sub_plans', 'subscription' => 'sub_subscriptions',
    'invoice' => 'sub_invoices', 'payment' => 'sub_payments', 'domain' => 'tenant_domains',
    'export' => 'report_exports', 'template' => 'notif_templates', 'message' => 'notif_messages',
    'transaction' => 'pay_transactions', 'method' => 'pay_methods', 'refund' => 'pay_refunds',
    'hold' => 'savings_holds', 'savings_account' => 'savings_accounts', 'savingsAccount' => 'savings_accounts',
];

$routes = $app['router']->getRoutes()->getRoutes();
$results = [];
foreach ($users as $probe) {
    foreach ($routes as $route) {
        if (!in_array('GET', $route->methods(), true)) {
            continue;
        }
        $uri = $route->uri();
        $unresolved = [];
        $path = preg_replace_callback('/\{(\w+)\??\}/', function ($m) use ($probe, $paramTables, $route, $uri, &$unresolved) {
            $name = $m[1];
            $table = $paramTables[$name] ?? null;
            if ($table === null) {
                // Infer from URI segment before the parameter: /loans/products/{x}
                $segments = explode('/', $uri);
                $pos = array_search($m[0], $segments, true);
                $prev = $pos > 0 ? str_replace('-', '_', $segments[$pos - 1]) : '';
                foreach ($GLOBALS['tableGuess'] ??= DB::select('SHOW TABLES') as $row) {
                    $t = array_values((array) $row)[0];
                    if (preg_match('/_' . preg_quote(rtrim($prev, 's'), '/') . 's?$/', $t)
                        && Illuminate\Support\Facades\Schema::hasColumn($t, 'id')) { $table = $t; break; }
                }
            }
            if ($table === null) { $unresolved[] = $name; return $m[0]; }
            $q = DB::table($table);
            $idTenant = $probe['id_tenant_id'] ?? $probe['tenant_id'] ?? null;
            if (Illuminate\Support\Facades\Schema::hasColumn($table, 'tenant_id') && $idTenant) {
                $q->where('tenant_id', $idTenant);
            } elseif (isset($probe['id_tenant_id'])) {
                // Cross-tenant probe only exercises tenant-owned tables.
                $unresolved[] = $name . ' (not tenant-owned)';
                return $m[0];
            }
            $id = $q->min('id');
            if ($id === null) { $unresolved[] = $name; return $m[0]; }
            return (string) $id;
        }, $uri);

        if ($unresolved !== []) {
            $results[] = ['user' => $probe['label'], 'uri' => $uri, 'name' => $route->getName(), 'status' => 'skipped_param', 'params' => $unresolved];
            continue;
        }

        $app['auth']->forgetGuards();
        $user = App\Models\User::query()->find($probe['user_id']);
        $request = Request::create('/' . ltrim($path, '/'), 'GET', [], [], [], [
            'HTTP_HOST' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost',
            'HTTP_ACCEPT' => 'text/html',
        ]);
        $session = $app['session']->driver();
        $session->flush();
        if (!empty($probe['tenant_id'])) {
            $session->put('active_tenant_id', $probe['tenant_id']);
        }
        $request->setLaravelSession($session);
        if ($user) {
            $app['auth']->guard('web')->setUser($user);
        }

        $exception = null;
        try {
            $response = $kernel->handle($request);
            $status = $response->getStatusCode();
            $exception = $response->exception ?? null;
            $location = $response->headers->get('Location');
        } catch (Throwable $e) {
            $status = 'uncaught';
            $exception = $e;
            $location = null;
        }
        $results[] = [
            'user' => $probe['label'],
            'uri' => $uri,
            'path' => $path,
            'name' => $route->getName(),
            'status' => $status,
            'redirect' => $location ? parse_url($location, PHP_URL_PATH) : null,
            // Phase 8: placeholder buttons (href="#") on a rendered page.
            'dummy_links' => isset($response) && $status === 200 ? preg_match_all('/<a[^>]*href="#"[^>]*class="[^"]*\bbtn\b/', (string) $response->getContent()) : 0,
            'exception' => $exception ? get_class($exception) . ': ' . mb_substr(str_replace($root . '/', '', preg_replace('/\s+/', ' ', $exception->getMessage())), 0, 240) : null,
            'exception_at' => $exception ? str_replace($root . '/', '', $exception->getFile()) . ':' . $exception->getLine() : null,
        ];
        $kernel->terminate($request, $response ?? new Illuminate\Http\Response());
        unset($response);
    }
}

$summary = [];
foreach ($results as $r) {
    $summary[$r['user']][(string) $r['status']] = ($summary[$r['user']][(string) $r['status']] ?? 0) + 1;
}
file_put_contents($target, json_encode(['database' => $db, 'summary' => $summary, 'results' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
fwrite(STDOUT, json_encode($summary, JSON_PRETTY_PRINT) . "\n");
