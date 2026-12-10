<?php
namespace App\Services\Platform;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class QueueMonitoringService
{
    public function jobs(array $filters)
    {
        $query = DB::table('sys_jobs');
        if (!empty($filters['queue'])) $query->where('queue', $filters['queue']);
        if (!empty($filters['search'])) $query->where('id', 'like', '%' . $filters['search'] . '%');
        return $query->orderByDesc('id')->paginate(20)->withQueryString();
    }

    public function batches()
    {
        return Schema::hasTable('sys_job_batches')
            ? DB::table('sys_job_batches')->orderByDesc('created_at_epoch')->limit(15)->get()
            : collect();
    }

    public function failed(array $filters)
    {
        $query = DB::table('sys_failed_jobs');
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
        if (!DB::table('sys_failed_jobs')->where('uuid', $uuid)->exists()) abort(404);
        $code = Artisan::call('queue:retry', ['id' => [$uuid]]);
        if ($code !== 0) throw ValidationException::withMessages(['job' => 'Laravel could not retry the failed job.']);
    }

    public function forget(string $uuid): void
    {
        $this->assertConfigured();
        if (!DB::table('sys_failed_jobs')->where('uuid', $uuid)->exists()) abort(404);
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
