<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WebhookDeliveryController extends Controller
{
    public function __construct(private PlatformAuditService $audit) {}

    public function index(Request $request)
    {
        $this->audit->table('sys_webhook_deliveries');
        $request->validate(['status' => 'nullable|string|max:100', 'tenant_id' => 'nullable|integer|min:1', 'event_id' => 'nullable|string|max:36']);
        $q = DB::table('sys_webhook_deliveries');
        if ($request->filled('status')) $q->where('status', $request->input('status'));
        if ($request->filled('tenant_id')) $q->where('tenant_id', $request->integer('tenant_id'));
        if ($request->filled('event_id')) $q->where('event_id', $request->input('event_id'));
        return view('platform.webhook-deliveries.index', ['records' => $q->orderByDesc('id')->paginate(20)->withQueryString(), 'tenants' => $this->audit->tenantOptions(),
            'statusOptions' => DB::table('sys_webhook_deliveries')->whereNotNull('status')->distinct()->orderBy('status')->pluck('status')
                ->mapWithKeys(fn ($v) => [(string) $v => ucfirst(str_replace('_', ' ', (string) $v))])->all()]);
    }

    public function show(int $id)
    {
        $this->audit->table('sys_webhook_deliveries');
        $record = DB::table('sys_webhook_deliveries')->where('id', $id)->first();
        abort_unless($record, 404);
        return view('platform.webhook-deliveries.show', ['record' => $record]);
    }
}
