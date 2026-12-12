<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\MicrofinanceBootstrapSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Production bootstrap of an empty database (Phase 9). docs/V1_OPERATIONS.md §2.
 *
 *   php artisan v1:install --check                                  preflight only, changes nothing
 *   php artisan v1:install --admin-email=owner@example.org          interactive password
 *   php artisan v1:install --admin-email=… --password-file=/root/pw  unattended (file chmod 600)
 *   printf '%s\n' "$PW" | php artisan v1:install --admin-email=… --password-stdin --no-interaction
 *
 * Steps: preflight → refuse a database that already holds institution data (that is an upgrade) →
 * migrations → reference data only (permission catalogue, default role definitions) → first platform
 * owner (v1:platform-admin) → post-checks. No default password, no tenant, client or money row is ever
 * created. Safe to re-run: completed steps are skipped.
 */
final class V1Install extends Command
{
    /** Tables whose rows mean "this is an institution's database, not an empty install". */
    public const BUSINESS_TABLES = ['tenant_institutions', 'tenant_users', 'client_profiles', 'loan_applications', 'loan_accounts', 'savings_accounts',
        'savings_transactions', 'loan_repayments', 'pay_transactions', 'acc_journal_entries'];

    public const EXTENSIONS = ['ctype', 'curl', 'dom', 'fileinfo', 'gd', 'iconv', 'json', 'libxml', 'mbstring', 'openssl',
        'pdo', 'pdo_mysql', 'simplexml', 'tokenizer', 'xml', 'xmlreader', 'xmlwriter', 'zip', 'zlib'];

    protected $signature = 'v1:install {--check : Run the preflight checks only}'
        .' {--admin-email= : Email of the first platform owner}'
        .' {--admin-name= : Display name of the first platform owner}'
        .' {--password-file= : File holding the owner password (first line, chmod 600)}'
        .' {--password-stdin : Read the owner password from standard input}';

    protected $description = 'Preflight and bootstrap an empty production database with the first platform owner';

    public function handle(): int
    {
        $checks = $this->preflight();
        $this->table(['Result', 'Check', 'Detail'], array_map(fn ($c) => [$c['level'], $c['check'], $c['detail']], $checks));
        $failed = array_filter($checks, fn ($c) => $c['level'] === 'FAIL');
        if ($failed) {
            $this->error(count($failed).' preflight check(s) failed. Nothing was changed.');
            return self::FAILURE;
        }
        if ($this->option('check')) {
            $this->info('Preflight passed. Nothing was changed.');
            return self::SUCCESS;
        }

        $data = $this->businessRows();
        if ($data) {
            $this->error('This database already holds institution data ('.implode(', ', array_map(fn ($t, $n) => "$t: $n", array_keys($data), $data))
                .'). v1:install only bootstraps an empty database; follow the upgrade procedure (docs/V1_OPERATIONS.md §3).');
            return self::FAILURE;
        }

        $email = trim((string) $this->option('admin-email'));
        $hasAdmin = Schema::hasTable('sys_users') && DB::table('sys_users')->where('is_platform_admin', 1)->where('status', 'active')->exists();
        if (!$hasAdmin && $email === '') {
            $this->error('--admin-email is required to provision the first platform owner.');
            return self::FAILURE;
        }

        $this->info('Running migrations…');
        if ($this->call('migrate', ['--force' => true]) !== 0) {
            $this->error('Migrations failed; re-run v1:install after fixing the cause (completed migrations are kept).');
            return self::FAILURE;
        }
        $this->info('Loading reference data (no institution, user, client or money rows)…');
        $this->call('db:seed', ['--class' => MicrofinanceBootstrapSeeder::class, '--force' => true]);

        if ($hasAdmin) {
            $this->info('An active platform owner already exists; not creating another.');
        } else {
            $options = ['email' => $email, '--name' => $this->option('admin-name') ?: null];
            if ($this->option('password-file')) {
                $options['--password-file'] = $this->option('password-file');
            }
            if ($this->option('password-stdin')) {
                $options['--password-stdin'] = true;
            }
            if ($this->call('v1:platform-admin', array_filter($options, fn ($v) => $v !== null)) !== 0) {
                $this->error('The platform owner was not created. The schema and reference data are installed; re-run v1:install with a valid password source.');
                return self::FAILURE;
            }
        }

        $post = $this->postChecks();
        $this->table(['Result', 'Post-check', 'Detail'], array_map(fn ($c) => [$c['level'], $c['check'], $c['detail']], $post));
        if (array_filter($post, fn ($c) => $c['level'] === 'FAIL')) {
            return self::FAILURE;
        }
        Log::notice('v1.install.completed', ['tables' => count(Schema::getTableListing())]);
        $this->info('Installed. Next: php artisan optimize, host cron for schedule:run, a supervised queue worker (docs/V1_OPERATIONS.md §2).');
        return self::SUCCESS;
    }

    /** @return list<array{level:string,check:string,detail:string}> */
    public function preflight(): array
    {
        $out = [];
        $add = function (string $level, string $check, string $detail) use (&$out): void {
            $out[] = compact('level', 'check', 'detail');
        };
        $production = app()->environment('production');

        $add(version_compare(PHP_VERSION, '8.4.1', '>=') ? 'OK' : 'FAIL', 'PHP version', PHP_VERSION.' (needs 8.4.1 or later)');
        $missing = array_values(array_filter(self::EXTENSIONS, fn ($e) => !extension_loaded($e)));
        $add($missing ? 'FAIL' : 'OK', 'PHP extensions', $missing ? 'missing: '.implode(', ', $missing) : count(self::EXTENSIONS).' present');
        $add(config('app.key') ? 'OK' : 'FAIL', 'APP_KEY', config('app.key') ? 'set' : 'empty: run php artisan key:generate once and back the key up with the database');
        $add($production ? 'OK' : 'WARN', 'APP_ENV', (string) config('app.env').($production ? '' : ' (production expected on a live server)'));
        $add($production && config('app.debug') ? 'FAIL' : 'OK', 'APP_DEBUG', config('app.debug') ? 'true' : 'false');
        $add(config('microfinance_access.seed_development_data') ? 'FAIL' : 'OK', 'MF_SEED_DEVELOPMENT_DATA', config('microfinance_access.seed_development_data') ? 'true: development data must never be enabled' : 'false');
        foreach ([storage_path(), storage_path('framework'), storage_path('logs'), base_path('bootstrap/cache')] as $dir) {
            $add(is_dir($dir) && is_writable($dir) ? 'OK' : 'FAIL', 'Writable', str_replace(base_path().'/', '', $dir));
        }
        $url = (string) config('app.url');
        $add(!$production || str_starts_with($url, 'https://') ? 'OK' : 'WARN', 'APP_URL', $url.(str_starts_with($url, 'https://') ? '' : ' (use https on a live server)'));
        $mailer = (string) config('mail.default');
        $add($production && in_array($mailer, ['log', 'array'], true) ? 'WARN' : 'OK', 'MAIL_MAILER', $mailer.(in_array($mailer, ['log', 'array'], true) ? ' (password resets and notifications will not be delivered)' : ''));
        $queue = (string) config('queue.default');
        $add($queue === 'sync' ? 'WARN' : 'OK', 'QUEUE_CONNECTION', $queue.($queue === 'sync' ? ' (database + a supervised worker recommended)' : ''));
        $add(config('communications.sms.webhook_secret') ? 'OK' : 'WARN', 'SMS_WEBHOOK_SECRET', 'needed before SMS delivery reports are accepted');

        $driver = (string) config('database.connections.'.config('database.default').'.driver');
        if (!in_array($driver, ['mysql', 'mariadb'], true)) {
            $add('FAIL', 'Database driver', $driver.' (MariaDB 10.6+ or MySQL 8.0+ required)');
            return $out;
        }
        try {
            $version = (string) DB::selectOne('select version() as v')->v;
            $maria = stripos($version, 'mariadb') !== false;
            $ok = $maria ? version_compare($version, '10.6', '>=') : version_compare($version, '8.0', '>=');
            $add($ok ? 'OK' : 'FAIL', 'Database server', $version);
            $engine = (string) (DB::selectOne('select @@default_storage_engine as e')->e ?? '');
            $configured = (string) config('database.connections.'.config('database.default').'.engine');
            $add(strcasecmp($configured, 'InnoDB') === 0 ? 'OK' : 'FAIL', 'Table engine', 'DB_ENGINE='.$configured.', server default '.$engine.' (new tables must be InnoDB)');
        } catch (Throwable $e) {
            $add('FAIL', 'Database connection', class_basename($e).': cannot connect with the configured credentials');
        }
        return $out;
    }

    /** @return array<string,int> business tables that hold rows */
    public function businessRows(): array
    {
        $rows = [];
        foreach (self::BUSINESS_TABLES as $table) {
            if (Schema::hasTable($table) && ($n = DB::table($table)->count()) > 0) {
                $rows[$table] = $n;
            }
        }
        return $rows;
    }

    /** @return list<array{level:string,check:string,detail:string}> */
    private function postChecks(): array
    {
        $out = [];
        $schema = DB::getDatabaseName();
        $notInnodb = DB::table('information_schema.tables')->where('table_schema', $schema)->where('table_type', 'BASE TABLE')
            ->where('engine', '<>', 'InnoDB')->pluck('table_name')->all();
        $out[] = ['level' => $notInnodb ? 'FAIL' : 'OK', 'check' => 'All tables InnoDB', 'detail' => $notInnodb ? implode(', ', $notInnodb) : 'yes'];
        $data = $this->businessRows();
        $out[] = ['level' => $data ? 'FAIL' : 'OK', 'check' => 'No institution or money rows', 'detail' => $data ? json_encode($data) : 'none'];
        $admins = \App\Services\Access\PlatformPermissionResolver::activeSuperAdministrators();
        $out[] = ['level' => $admins >= 1 ? 'OK' : 'FAIL', 'check' => 'Active platform owner (Super Administrator role, D-5)', 'detail' => (string) $admins];
        $perms = DB::table('sys_permissions')->count();
        $out[] = ['level' => $perms > 0 ? 'OK' : 'FAIL', 'check' => 'Permission catalogue', 'detail' => $perms.' codes'];
        return $out;
    }
}
