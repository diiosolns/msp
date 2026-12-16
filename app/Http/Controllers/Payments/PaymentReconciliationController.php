<?php
namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Services\Payments\{PaymentsAccess, PaymentReconciliationService};
use App\Services\Reconciliation\ReconciliationScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Payments > Reconciliations (provider settlement). Keeps the original entry screen (paste "reference,amount"
 * lines) and adds file import, scope, window, investigation, maker/checker approval, supersession and export.
 */
final class PaymentReconciliationController extends Controller
{
    public function __construct(
        private readonly PaymentsAccess $a,
        private readonly PaymentReconciliationService $service,
        private readonly ReconciliationScope $scope,
    ) {}

    public function index(Request $r)
    {
        $f = $this->a->filters($r);
        $q = $this->service->visible();
        if ($s = $f['provider'] ?? null) $q->where('provider', $s);
        if ($s = $f['status'] ?? null) $q->where('status', $s);
        if ($s = $f['q'] ?? null) $q->where('provider', 'like', "%$s%");
        if (!empty($f['from'])) $q->whereDate('reconciliation_date', '>=', $f['from']);
        if (!empty($f['to'])) $q->whereDate('reconciliation_date', '<=', $f['to']);
        $records = $q->orderByDesc('reconciliation_date')->orderByDesc('id')->paginate($this->a->size($f))->withQueryString();
        $counts = DB::table('pay_reconciliation_lines')->where('tenant_id', $this->a->tenant())
            ->whereIn('reconciliation_id', $records->pluck('id')->all() ?: [0])->selectRaw('reconciliation_id, COUNT(*) c')->groupBy('reconciliation_id')->pluck('c', 'reconciliation_id');
        foreach ($records as $rec) {
            $rec->pay_reconciliation_lines_count = $counts[$rec->id] ?? 0;
        }
        return view('payments.reconciliations.index', ['records' => $records,
            'canWrite' => $this->scope->wide('payments.reconciliations.create') || $this->scope->branches('payments.reconciliations.create')]);
    }

    public function show(Request $r, int $reconciliation)
    {
        $record = $this->service->find($reconciliation);
        $filter = $r->validate(['only' => 'nullable|in:exceptions,all'])['only'] ?? 'all';
        $lines = $this->service->lines($record)->when($filter === 'exceptions', fn ($q) => $q->whereNotNull('l.exception'))
            ->orderByRaw("CASE l.side WHEN 'statement' THEN 0 ELSE 1 END")->orderBy('l.line_no')->orderBy('l.id')->paginate(100)->withQueryString();
        $branch = $record->branch_id === null ? null : (int) $record->branch_id;
        $can = [
            'create' => $this->scope->can('payments.reconciliations.create', $branch),
            'investigate' => $this->scope->can('payments.reconciliations.investigate', $branch),
            'approve' => $this->scope->can('payments.reconciliations.approve', $branch),
            'export' => $this->scope->can('payments.reconciliations.export', $branch),
        ];
        $me = (int) auth()->id();
        $independent = $me !== (int) $record->prepared_by && $me !== (int) $record->submitted_by;
        $events = $this->scope->events('provider', (int) $record->id);
        $import = $record->import_id ? DB::table('pay_reconciliation_imports')->where('tenant_id', $this->a->tenant())->where('id', $record->import_id)->first() : null;
        $integration = $record->integration_id ? DB::table('tenant_integrations')->where('tenant_id', $this->a->tenant())->where('id', $record->integration_id)->first(['id', 'provider', 'display_name']) : null;
        $users = DB::table('sys_users')->whereIn('id', array_filter([$record->prepared_by, $record->submitted_by, $record->approved_by, $record->returned_by, $record->assigned_to]))->pluck('name', 'id');
        return view('payments.reconciliations.show', compact('record', 'lines', 'can', 'independent', 'events', 'import', 'integration', 'users', 'filter')
            + ['canApprove' => $can['approve']]);
    }

    public function create()
    {
        abort_unless($this->scope->wide('payments.reconciliations.create') || $this->scope->branches('payments.reconciliations.create'), 403);
        $tenant = $this->a->tenant();
        return view('payments.reconciliations.create', [
            'integrations' => DB::table('tenant_integrations')->where('tenant_id', $tenant)->orderBy('provider')->get(['id', 'provider', 'display_name']),
            'branches' => DB::table('branch_offices')->where('tenant_id', $tenant)->whereIn('id', $this->scope->branches('payments.reconciliations.create') ?: [0])->orderBy('name')->get(['id', 'name']),
            'wide' => $this->scope->wide('payments.reconciliations.create'),
            'timezone' => DB::table('tenant_institutions')->where('id', $tenant)->value('timezone') ?: config('app.timezone'),
            'currency' => DB::table('tenant_institutions')->where('id', $tenant)->value('currency_code') ?: 'TZS',
        ]);
    }

    public function store(Request $r): RedirectResponse
    {
        // The window pickers send "2026-12-01T00:00" (or with seconds); the service expects "2026-12-01 00:00:00".
        foreach (['window_start', 'window_end'] as $field) {
            $value = trim((string) $r->input($field));
            if (preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(:\d{2})?$/', $value, $m)) {
                $r->merge([$field => $m[1] . ' ' . $m[2] . ($m[3] ?? ':00')]);
            }
        }
        $data = $r->validate([
            'integration_id' => 'required|integer|min:1', 'branch_id' => 'nullable|integer|min:1',
            'currency_code' => ['required', 'string', 'size:3', \App\Support\FormOptions::currencyRule(null, $this->a->tenant())], 'direction' => ['required', Rule::in(['inbound', 'outbound'])],
            'window_start' => 'required|date_format:Y-m-d H:i:s', 'window_end' => 'required|date_format:Y-m-d H:i:s',
            'statement_timezone' => ['required', 'timezone:all'], 'cutoff_grace_minutes' => 'required|integer|min:0|max:1440',
            'source_evidence' => 'required|string|min:5|max:500',
            'statement_lines' => 'required_without:statement_file|nullable|string|max:2000000',
            'statement_file' => 'required_without:statement_lines|nullable|file|max:4096|mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel',
        ]);
        [$text, $name] = $this->statement($r, $data);
        $id = $this->service->prepare($data, $text, $name);
        return redirect()->route('payments.reconciliations.show', $id)->with('success', 'Statement imported and compared with the internal payment population. Nothing was settled or posted.');
    }

    public function recompute(int $reconciliation): RedirectResponse
    {
        $record = $this->service->find($reconciliation, 'payments.reconciliations.create');
        abort_unless($record->workflow === 'v1' && in_array($record->status, ['draft', 'returned'], true), 422, 'Only an open reconciliation is recomputed by hand.');
        $this->service->recompute($reconciliation);
        return back()->with('success', 'Recomputed from the statement and the current internal payments.');
    }

    public function assign(Request $r, int $reconciliation): RedirectResponse
    {
        $data = $r->validate(['assigned_to' => 'required|integer|min:1', 'note' => 'nullable|string|max:1000']);
        $this->service->assign($reconciliation, (int) $data['assigned_to'], $data['note'] ?? null);
        return back()->with('success', 'Investigation assigned.');
    }

    public function investigate(Request $r, int $reconciliation, int $line): RedirectResponse
    {
        $data = $r->validate(['note' => 'required|string|min:3|max:2000', 'assigned_to' => 'nullable|integer|min:1']);
        $this->service->investigate($reconciliation, $line, $data['note'], isset($data['assigned_to']) ? (int) $data['assigned_to'] : null);
        return back()->with('success', 'Investigation note recorded.');
    }

    public function rematch(Request $r, int $reconciliation, int $line): RedirectResponse
    {
        $data = $r->validate(['payment_transaction_id' => 'nullable|integer|min:1', 'note' => 'required|string|min:5|max:1000', 'lock_version' => 'required|integer|min:0']);
        $this->service->rematch($reconciliation, $line, isset($data['payment_transaction_id']) ? (int) $data['payment_transaction_id'] : null, $data['note'], (int) $data['lock_version']);
        return back()->with('success', 'Line rematched and recomputed.');
    }

    public function timing(Request $r, int $reconciliation, int $line): RedirectResponse
    {
        $data = $r->validate(['timing' => 'required|boolean', 'note' => 'required|string|min:5|max:1000', 'lock_version' => 'required|integer|min:0']);
        $this->service->markTiming($reconciliation, $line, (bool) $data['timing'], $data['note'], (int) $data['lock_version']);
        return back()->with('success', 'Timing decision recorded and recomputed.');
    }

    public function feeJournal(Request $r, int $reconciliation): RedirectResponse
    {
        $data = $r->validate(['posting_date' => 'required|date_format:Y-m-d']);
        $journal = $this->service->draftFeeJournal($reconciliation, $data['posting_date']);
        return redirect()->route('accounting.journals.show', $journal)->with('success', 'Fee journal drafted. Submit it for approval and posting, then recompute.');
    }

    public function submit(Request $r, int $reconciliation): RedirectResponse
    {
        $data = $r->validate(['lock_version' => 'required|integer|min:0']);
        $this->service->submit($reconciliation, (int) $data['lock_version']);
        return back()->with('success', 'Submitted for independent approval.');
    }

    public function returnForCorrection(Request $r, int $reconciliation): RedirectResponse
    {
        $data = $r->validate(['reason' => 'required|string|min:10|max:2000', 'lock_version' => 'required|integer|min:0']);
        $this->service->returnForCorrection($reconciliation, $data['reason'], (int) $data['lock_version']);
        return back()->with('success', 'Returned to the preparer for correction.');
    }

    public function approve(Request $r, int $reconciliation): RedirectResponse
    {
        $data = $r->validate(['lock_version' => 'required|integer|min:0']);
        $this->service->approve($reconciliation, (int) $data['lock_version']);
        return back()->with('success', 'Reconciliation approved and locked.');
    }

    public function supersede(Request $r, int $reconciliation): RedirectResponse
    {
        $data = $r->validate(['reason' => 'required|string|min:10|max:1000', 'statement_lines' => 'nullable|string|max:2000000',
            'statement_file' => 'nullable|file|max:4096|mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel']);
        [$text, $name] = ($r->hasFile('statement_file') || !empty($data['statement_lines'])) ? $this->statement($r, $data) : [null, null];
        $id = $this->service->supersede($reconciliation, $text, $name, $data['reason']);
        return redirect()->route('payments.reconciliations.show', $id)->with('success', 'Superseding version prepared. The earlier version stays readable.');
    }

    public function export(int $reconciliation): Response
    {
        $body = $this->service->export($reconciliation);
        return response($body, 200, ['Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="provider-reconciliation-' . $reconciliation . '.csv"', 'Cache-Control' => 'no-store']);
    }

    /** @return array{0:string,1:?string} */
    private function statement(Request $r, array $data): array
    {
        if ($r->hasFile('statement_file')) {
            $file = $r->file('statement_file');
            return [(string) file_get_contents($file->getRealPath()), $file->getClientOriginalName()];
        }
        return [(string) $data['statement_lines'], null];
    }
}
