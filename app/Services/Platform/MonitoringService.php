<?php
namespace App\Services\Platform;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MonitoringService
{
    public function health(): array
    {
        $checks = [];
        try {
            DB::select('SELECT 1');
            $checks['database'] = ['status' => 'healthy', 'detail' => 'Database query succeeded'];
        } catch (Throwable $e) {
            $checks['database'] = ['status' => 'error', 'detail' => 'Database connection failed'];
        }

        try {
            $key = 'platform:health:' . bin2hex(random_bytes(8));
            Cache::put($key, 'ok', 30);
            $ok = Cache::get($key) === 'ok';
            Cache::forget($key);
            $checks['cache'] = ['status' => $ok ? 'healthy' : 'warning', 'detail' => $ok ? 'Cache read/write succeeded' : 'Cache verification failed'];
        } catch (Throwable $e) {
            $checks['cache'] = ['status' => 'error', 'detail' => 'Cache operation failed'];
        }

        try {
            $disk = Storage::disk(config('filesystems.default'));
            $key = 'monitoring/' . bin2hex(random_bytes(8)) . '.txt';
            $written = $disk->put($key, 'health-check');
            $ok = $written !== false && $disk->get($key) === 'health-check';
            $disk->delete($key);
            $checks['storage'] = ['status' => $ok ? 'healthy' : 'warning', 'detail' => $ok ? 'Storage read/write succeeded' : 'Storage verification failed'];
        } catch (Throwable $e) {
            $checks['storage'] = ['status' => 'error', 'detail' => 'Storage operation failed'];
        }

        foreach ([QueueMonitoringService::jobsTable() => 'jobs', QueueMonitoringService::failedTable() => 'failed_jobs',
            QueueMonitoringService::batchesTable() => 'batches', 'tenant_integrations' => 'integrations'] as $table => $key) {
            try {
                $checks[$key] = Schema::hasTable($table)
                    ? ['status' => 'healthy', 'detail' => DB::table($table)->count() . ' records']
                    : ['status' => 'warning', 'detail' => 'Table ' . $table . ' is missing'];
            } catch (Throwable $e) {
                $checks[$key] = ['status' => 'error', 'detail' => 'Unable to query ' . $table];
            }
        }
        return $checks;
    }

    public function recentLogs(int $limit = 40): array
    {
        // Logs can contain personal data and secrets; disabled unless explicitly opted in.
        if (!config('platform_monitoring.show_redacted_logs', false)) return [];
        $path = storage_path('logs/laravel.log');
        if (!is_file($path) || !is_readable($path)) return [];
        try {
            $file = new \SplFileObject($path, 'r');
            $file->seek(PHP_INT_MAX);
            $last = $file->key();
        } catch (Throwable $e) {
            return [];
        }
        $lines = [];
        for ($i = $last; $i >= 0 && count($lines) < $limit; $i--) {
            $file->seek($i);
            $line = trim((string) $file->current());
            if ($line === '' || !preg_match('/^\[\d{4}-\d{2}-\d{2}/', $line)) continue;
            // Only emit timestamps and log levels, never raw messages.
            if (preg_match('/^\[([^\]]+)\]\s+\S+\.(\w+):/', $line, $m)) {
                $lines[] = ['time' => $m[1], 'level' => strtoupper($m[2])];
            }
        }
        return $lines;
    }
}
