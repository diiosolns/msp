<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\QueueMonitoringService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class JobMonitoringController extends Controller
{
    public function index(Request $request, QueueMonitoringService $service)
    {
        $filters = $request->validate(['queue' => 'nullable|string|max:255', 'search' => 'nullable|string|max:100']);
        return view('platform.monitoring.jobs', [
            'jobs' => $service->jobs($filters),
            'batches' => $service->batches(),
            'queueNames' => DB::table('sys_jobs')->distinct()->orderBy('queue')->pluck('queue'),
            'counts' => [
                'pending' => DB::table('sys_jobs')->whereNull('reserved_at')->count(),
                'reserved' => DB::table('sys_jobs')->whereNotNull('reserved_at')->count(),
                'failed' => Schema::hasTable('sys_failed_jobs') ? DB::table('sys_failed_jobs')->count() : null,
            ],
        ]);
    }
}
