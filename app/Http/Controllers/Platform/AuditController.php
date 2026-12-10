<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditController extends Controller
{
    public function __construct(private PlatformAuditService $audit) {}

    public function index(Request $request)
    {
        $this->audit->table('audit_logs');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'tenant_id' => ['nullable', 'integer', 'min:1'],
            'action' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $q = DB::table('audit_logs as a');
        if ($request->filled('search')) {
            $term = '%'.$request->input('search').'%';
            $q->where(fn($x) => $x->where('a.action', 'like', $term)
                ->orWhere('a.entity_type', 'like', $term)
                ->orWhere('a.correlation_id', 'like', $term));
        }
        if ($request->filled('tenant_id')) $q->where('a.tenant_id', $filters['tenant_id']);
        if ($request->filled('action')) $q->where('a.action', $filters['action']);
        if ($request->filled('from')) $q->whereDate('a.occurred_at', '>=', $filters['from']);
        if ($request->filled('to')) $q->whereDate('a.occurred_at', '<=', $filters['to']);
        $records = $q->select('a.*')->orderByDesc('a.occurred_at')->orderByDesc('a.id')->paginate(20)->withQueryString();
        $actions = DB::table('audit_logs')->distinct()->orderBy('action')->pluck('action');
        return view('platform.audit.index', ['records' => $records, 'actions' => $actions, 'tenants' => $this->audit->tenantOptions()]);
    }

    public function show(int $id)
    {
        $this->audit->table('audit_logs');
        $record = DB::table('audit_logs')->where('id', $id)->first();
        abort_unless($record, 404);
        return view('platform.audit.show', [
            'record' => $record,
            'before' => $this->audit->safeJson($record->before_values),
            'after' => $this->audit->safeJson($record->after_values),
        ]);
    }
}
