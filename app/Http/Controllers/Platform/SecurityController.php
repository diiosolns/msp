<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SecurityController extends Controller
{
    public function __construct(private PlatformAuditService $audit) {}

    public function index(Request $request)
    {
        $this->audit->table('audit_security_events');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'tenant_id' => ['nullable', 'integer', 'min:1'],
            'severity' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $q = DB::table('audit_security_events');
        if ($request->filled('search')) {
            $term = '%'.$request->input('search').'%';
            $q->where(fn($x) => $x->where('event_type', 'like', $term)->orWhere('ip_address', 'like', $term));
        }
        if ($request->filled('tenant_id')) $q->where('tenant_id', $filters['tenant_id']);
        if ($request->filled('severity')) $q->where('severity', $filters['severity']);
        if ($request->filled('from')) $q->whereDate('occurred_at', '>=', $filters['from']);
        if ($request->filled('to')) $q->whereDate('occurred_at', '<=', $filters['to']);
        $records = $q->orderByDesc('occurred_at')->orderByDesc('id')->paginate(20)->withQueryString();
        $severities = DB::table('audit_security_events')->distinct()->orderBy('severity')->pluck('severity');
        return view('platform.security.index', ['records' => $records, 'severities' => $severities, 'tenants' => $this->audit->tenantOptions()]);
    }

    public function show(int $id)
    {
        $this->audit->table('audit_security_events');
        $record = DB::table('audit_security_events')->where('id', $id)->first();
        abort_unless($record, 404);
        return view('platform.security.show', ['record' => $record, 'details' => $this->audit->safeJson($record->details)]);
    }
}
