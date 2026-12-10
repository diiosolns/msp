<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\MonitoringService;
use Illuminate\Http\Request;

class MonitoringController extends Controller
{
    public function index(Request $request, MonitoringService $monitor)
    {
        return view('platform.monitoring.health', [
            'checks' => $monitor->health(),
            'logs' => $monitor->recentLogs(),
            'checkedAt' => now(),
        ]);
    }
}
