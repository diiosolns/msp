<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentWebhookEventController extends Controller
{
    public function __construct(private PlatformAuditService $audit) {}

    public function index(Request $request)
    {
        $this->audit->table('pay_webhook_events');
        $request->validate(['search' => 'nullable|string|max:150', 'tenant_id' => 'nullable|integer|min:1', 'status' => 'nullable|string|max:100']);
        $q = DB::table('pay_webhook_events');
        if ($request->filled('search')) {
            $term = '%'.$request->input('search').'%';
            $q->where(fn($x) => $x->where('provider', 'like', $term)->orWhere('provider_event_id', 'like', $term));
        }
        if ($request->filled('tenant_id')) $q->where('tenant_id', $request->integer('tenant_id'));
        if ($request->filled('status')) $q->where('processing_status', $request->input('status'));
        return view('platform.payment-webhooks.index', ['records' => $q->orderByDesc('received_at')->paginate(20)->withQueryString(), 'tenants' => $this->audit->tenantOptions()]);
    }

    public function show(int $id)
    {
        $this->audit->table('pay_webhook_events');
        $record = DB::table('pay_webhook_events')->where('id', $id)->first();
        abort_unless($record, 404);
        return view('platform.payment-webhooks.show', ['record' => $record]);
    }
}
