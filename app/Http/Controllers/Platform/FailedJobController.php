<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\QueueMonitoringService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FailedJobController extends Controller
{
    public function index(Request $request, QueueMonitoringService $service)
    {
        $filters = $request->validate(['queue' => 'nullable|string|max:255', 'search' => 'nullable|string|max:100']);
        return view('platform.monitoring.failed-jobs', [
            'jobs' => $service->failed($filters),
            'queueNames' => DB::table(\App\Services\Platform\QueueMonitoringService::failedTable())->distinct()->orderBy('queue')->pluck('queue'),
            'actionsEnabled' => $service->actionAvailable(),
        ]);
    }

    public function show(string $uuid)
    {
        $job = DB::table(\App\Services\Platform\QueueMonitoringService::failedTable())->where('uuid', $uuid)->first();
        abort_unless($job, 404);
        // Payload and full exception intentionally not exposed: may contain secrets or PII.
        return view('platform.monitoring.failed-job', ['job' => $job]);
    }

    public function retry(string $uuid, QueueMonitoringService $service)
    {
        $service->retry($uuid);
        return redirect()->route('platform.monitoring.failed-jobs')->with('success', 'Retry command completed. Verify the queue worker processes the job.');
    }

    public function forget(string $uuid, QueueMonitoringService $service)
    {
        $service->forget($uuid);
        return redirect()->route('platform.monitoring.failed-jobs')->with('success', 'Failed-job record removed.');
    }
}
