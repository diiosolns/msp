<?php
namespace App\Services\Platform;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class QueueMonitoringService
{
    /** The table the database queue driver writes (config queue.connections.database.table), not a copy. */
    public static function jobsTable(): string
    {
        return (string) config('queue.connections.database.table', 'jobs');
    }

    public static function failedTable(): string
    {
        return (string) config('queue.failed.table', 'sys_failed_jobs');
    }

    public static function batchesTable(): string
    {
        return (string) config('queue.batching.table', 'job_batches');
    }

    public function jobs(array $filters)
    {
        $table = self::jobsTable();
        $query = DB::table($table)->select('*');
        if (!Schema::hasColumn($table, 'created_at_epoch')) $query->addSelect(DB::raw('created_at as created_at_epoch'));
        if (!empty($filters['queue'])) $query->where('queue', $filters['queue']);
        if (!empty($filters['search'])) $query->where('id', 'like', '%' . $filters['search'] . '%');
        return $query->orderByDesc('id')->paginate(20)->withQueryString();
    }

    public function batches()
    {
        $table = self::batchesTable();
        if (!Schema::hasTable($table)) return collect();
        $laravel = !Schema::hasColumn($table, 'batch_id'); // Laravel's own layout: id is the batch id, created_at an epoch
        return DB::table($table)->select('*')
            ->when($laravel, fn ($q) => $q->addSelect(DB::raw('id as batch_id'), DB::raw('created_at as created_at_epoch')))
            ->orderByDesc($laravel ? 'created_at' : 'created_at_epoch')->limit(15)->get();
    }

    public function failed(array $filters)
    {
        $query = DB::table(self::failedTable());
        if (!empty($filters['queue'])) $query->where('queue', $filters['queue']);
        if (!empty($filters['search'])) $query->where(function ($q) use ($filters) {
            $q->where('uuid', 'like', '%' . $filters['search'] . '%')
              ->orWhere('id', 'like', '%' . $filters['search'] . '%');
        });
        return $query->orderByDesc('failed_at')->paginate(20)->withQueryString();
    }

    public function actionAvailable(): bool
    {
        return config('queue.failed.driver') === 'database-uuids'
            && config('queue.failed.table') === 'sys_failed_jobs'
            && config('queue.failed.database') === config('database.default');
    }

    public function retry(string $uuid): void
    {
        $this->assertConfigured();
        if (!DB::table(self::failedTable())->where('uuid', $uuid)->exists()) abort(404);
        $code = Artisan::call('queue:retry', ['id' => [$uuid]]);
        if ($code !== 0) throw ValidationException::withMessages(['job' => 'Laravel could not retry the failed job.']);
    }

    public function forget(string $uuid): void
    {
        $this->assertConfigured();
        if (!DB::table(self::failedTable())->where('uuid', $uuid)->exists()) abort(404);
        $code = Artisan::call('queue:forget', ['id' => $uuid]);
        if ($code !== 0) throw ValidationException::withMessages(['job' => 'Laravel could not forget the failed job.']);
    }

    private function assertConfigured(): void
    {
        if (!$this->actionAvailable()) {
            throw ValidationException::withMessages(['job' => 'Failed-job provider must be database-uuids with table sys_failed_jobs on the default database before actions can run.']);
        }
    }
}
