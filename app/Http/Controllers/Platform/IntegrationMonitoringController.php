<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\IntegrationMonitoringService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IntegrationMonitoringController extends Controller
{
    public function index(Request $request, IntegrationMonitoringService $service)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'status' => 'nullable|string|max:255',
            'type' => 'nullable|string|max:255',
        ]);
        return view('platform.monitoring.integrations', [
            'integrations' => $service->browse($filters),
            'summary' => $service->summary(),
            'types' => DB::table('tenant_integrations')->distinct()->orderBy('integration_type')->pluck('integration_type'),
        ]);
    }

    public function show(int $id)
    {
        $integration = DB::table('tenant_integrations as i')
            ->leftJoin('tenant_institutions as t', 't.id', '=', 'i.tenant_id')
            ->select('i.id', 'i.tenant_id', 'i.provider', 'i.integration_type', 'i.display_name', 'i.status', 'i.last_synced_at', 'i.created_at', 'i.updated_at', 't.legal_name')
            ->where('i.id', $id)->first();
        abort_unless($integration, 404);
        return view('platform.monitoring.integration', compact('integration'));
    }

    public function updateStatus(Request $request, int $id, IntegrationMonitoringService $service)
    {
        $data = $request->validate(['status' => 'required|in:active,disabled']);
        $service->changeStatus($id, $data['status']);
        return back()->with('success', 'Integration status updated. No external synchronization was triggered.');
    }
}
