<?php

declare(strict_types=1);

namespace Tests\Feature\V1;

use App\Console\Commands\V1Install;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 9: production bootstrap on an empty database (`v1:install`, `v1:platform-admin`).
 * Runs in its own disposable database `msp_install_test`.
 */
final class InstallBootstrapTest extends TestCase
{
    private const DB = 'msp_install_test';
    private const PASSWORD = 'Str0ng!Owner#Pass2026';
    private string $originalDb;
    private string $pwFile;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Requires the mysql driver against MariaDB (phpunit.mariadb.xml).');
        }
        $this->originalDb = (string) config('database.connections.mysql.database');
        DB::statement('DROP DATABASE IF EXISTS `'.self::DB.'`');
        DB::statement('CREATE DATABASE `'.self::DB.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        config(['database.connections.mysql.database' => self::DB]);
        DB::purge('mysql');
        $this->pwFile = tempnam(sys_get_temp_dir(), 'mspw');
        file_put_contents($this->pwFile, self::PASSWORD."\n");
        chmod($this->pwFile, 0600);
    }

    protected function tearDown(): void
    {
        if (isset($this->pwFile) && is_file($this->pwFile)) {
            unlink($this->pwFile);
        }
        if (isset($this->originalDb)) {
            config(['database.connections.mysql.database' => $this->originalDb]);
            DB::purge('mysql');
            DB::statement('DROP DATABASE IF EXISTS `'.self::DB.'`');
        }
        parent::tearDown();
    }

    private function install(array $options = []): array
    {
        $code = Artisan::call('v1:install', $options + ['--no-interaction' => true]);
        return [$code, Artisan::output()];
    }

    public function test_empty_database_is_bootstrapped_with_one_owner_and_no_institution_data(): void
    {
        [$code, $out] = $this->install(['--check' => true]);
        $this->assertSame(0, $code, $out);
        $this->assertFalse(Schema::hasTable('migrations'), '--check changes nothing.');

        [$code, $out] = $this->install(['--admin-email' => 'Owner@Example.test', '--admin-name' => 'Platform Owner', '--password-file' => $this->pwFile]);
        $this->assertSame(0, $code, $out);
        $this->assertStringNotContainsString(self::PASSWORD, $out);
        $this->assertStringNotContainsString(self::PASSWORD, (string) @file_get_contents(storage_path('logs/laravel.log')));

        $owner = DB::table('sys_users')->where('status', '<>', 'system')->sole();
        $this->assertSame(1, DB::table('sys_users')->where('status', 'system')->count(), 'The scheduled-task identity (D-41) is created once and is not a platform admin.');
        $this->assertSame(0, (int) DB::table('sys_users')->where('status', 'system')->value('is_platform_admin'));
        $this->assertSame('owner@example.test', $owner->email);
        $this->assertSame(1, (int) $owner->is_platform_admin);
        $this->assertSame('active', $owner->status);
        $this->assertTrue(Hash::check(self::PASSWORD, $owner->password));
        $this->assertSame([], app(V1Install::class)->businessRows());
        $this->assertSame(0, DB::table('information_schema.tables')->where('table_schema', self::DB)
            ->where('table_type', 'BASE TABLE')->where('engine', '<>', 'InnoDB')->count());
        $this->assertGreaterThan(200, DB::table('sys_permissions')->count());
        $pending = array_diff(array_map(fn ($f) => basename($f, '.php'), glob(database_path('migrations/*.php'))), DB::table('migrations')->pluck('migration')->all());
        $this->assertSame([], array_values($pending), 'Every migration ran.');

        // Re-running is safe: nothing new, no second owner.
        [$code, $out] = $this->install();
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('already exists', $out);
        $this->assertSame(1, DB::table('sys_users')->where('status', '<>', 'system')->count());

        // The owner can sign in to the platform.
        $this->post('/login', ['email' => 'owner@example.test', 'password' => self::PASSWORD])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_unsafe_password_sources_and_existing_data_are_refused(): void
    {
        chmod($this->pwFile, 0644);
        [$code, $out] = $this->install(['--admin-email' => 'owner@example.test', '--admin-name' => 'Owner', '--password-file' => $this->pwFile]);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('readable by group or others', $out);
        $this->assertSame(0, DB::table('sys_users')->where('status', '<>', 'system')->count());

        [$code, $out] = $this->install(['--admin-email' => 'owner@example.test', '--admin-name' => 'Owner']);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('No password source', $out);
        $this->assertSame(0, DB::table('sys_users')->where('status', '<>', 'system')->count(), 'No default password: without a source no owner is created.');

        // A database holding an institution is an upgrade, never an install.
        DB::table('tenant_institutions')->insert(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'code' => 'EXIST', 'slug' => 'exist', 'legal_name' => 'Existing', 'institution_type' => 'microfinance', 'email' => 'exist@example.test', 'country_code' => 'TZ', 'currency_code' => 'TZS', 'timezone' => 'Africa/Dar_es_Salaam',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        chmod($this->pwFile, 0600);
        [$code, $out] = $this->install(['--admin-email' => 'owner@example.test', '--admin-name' => 'Owner', '--password-file' => $this->pwFile]);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('already holds institution data', $out);
        $this->assertSame(0, DB::table('sys_users')->where('status', '<>', 'system')->count());
    }

    public function test_preflight_blocks_debug_mode_in_production(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => true]);
        [$code, $out] = $this->install(['--admin-email' => 'owner@example.test', '--password-file' => $this->pwFile]);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('Nothing was changed', $out);
        $this->assertFalse(Schema::hasTable('migrations'));
    }
}
