<?php
namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Accounting\AccBankAccount;
use App\Services\Accounting\{BankReconciliationService, BankingAccess, BankingDateFilter};
use App\Services\Reconciliation\ReconciliationScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class BankReconciliationController extends Controller
{
    public function __construct(
        private readonly BankReconciliationService $service,
        private readonly BankingAccess $access,
        private readonly ReconciliationScope $scope,
    ) {}

    public function index(Request $request)
    {
        $records = $this->service->query($request)->orderByDesc('period_end')->orderByDesc('id')->paginate($this->access->pageSize())->withQueryString();
        $branches = $this->access->branches();
        $dates = BankingDateFilter::resolve($request);
        $bankAccounts = AccBankAccount::query()->where('tenant_id', $this->access->tenantId())
            ->whereIn('branch_id', $this->scope->branches('accounting.bank_reconciliations.view') ?: [0])->orderBy('bank_name')->get(['id', 'account_name', 'bank_name']);
        $canCreate = (bool) $this->scope->branches('accounting.bank_reconciliations.create');
        return view('accounting.bank-reconciliations.index', compact('records', 'branches', 'bankAccounts', 'dates', 'canCreate'));
    }

    public function show(Request $request, int $bank_reconciliation)
    {
        $header = $this->service->header($bank_reconciliation);
        $record = $this->service->find($bank_reconciliation);
        $lines = $this->service->lines($record, $request);
        $items = $this->service->bookItems($bank_reconciliation);
        $branch = (int) $header->account_branch_id;
        $can = [];
        foreach (['create', 'investigate', 'approve', 'export'] as $a) {
            $can[$a] = $this->scope->can('accounting.bank_reconciliations.' . $a, $branch);
        }
        $me = (int) auth()->id();
        $independent = $me !== (int) $header->prepared_by && $me !== (int) $header->submitted_by;
        $events = $this->scope->events('bank', $bank_reconciliation);
        return view('accounting.bank-reconciliations.show', compact('record', 'header', 'lines', 'items', 'can', 'independent', 'events'));
    }

    public function create()
    {
        $branches = $this->scope->branches('accounting.bank_reconciliations.create');
        abort_unless($branches, 403);
        $accounts = DB::table('acc_bank_accounts')->where('tenant_id', $this->access->tenantId())->whereIn('branch_id', $branches)
            ->where('status', 'active')->orderBy('bank_name')->get(['id', 'bank_name', 'account_name', 'currency_code', 'branch_id']);
        return view('accounting.bank-reconciliations.create', compact('accounts'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bank_account_id' => 'required|integer|min:1', 'period_start' => 'required|date_format:Y-m-d', 'period_end' => 'required|date_format:Y-m-d',
            'statement_opening' => 'required|string|max:30', 'statement_closing' => 'required|string|max:30',
            'source_evidence' => 'required|string|min:5|max:500',
            'statement_lines' => 'required_without:statement_file|nullable|string|max:2000000',
            'statement_file' => 'required_without:statement_lines|nullable|file|max:4096|mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel',
        ]);
        [$text, $name] = $this->statement($request, $data);
        $id = $this->service->prepare($data, $text, $name);
        return redirect()->route('accounting.bank-reconciliations.show', $id)->with('success', 'Statement imported and matched against posted ledger lines.');
    }

    public function recompute(int $bank_reconciliation): RedirectResponse
    {
        $h = $this->service->header($bank_reconciliation, 'accounting.bank_reconciliations.create');
        abort_unless($h->workflow === 'v1' && in_array($h->status, ['draft', 'returned'], true), 422, 'Only an open reconciliation is recomputed by hand.');
        $this->service->recompute($bank_reconciliation);
        return back()->with('success', 'Recomputed from the statement and the posted ledger.');
    }

    public function assign(Request $request, int $bank_reconciliation): RedirectResponse
    {
        $data = $request->validate(['assigned_to' => 'required|integer|min:1', 'note' => 'nullable|string|max:1000']);
        $this->service->assign($bank_reconciliation, (int) $data['assigned_to'], $data['note'] ?? null);
        return back()->with('success', 'Investigation assigned.');
    }

    public function investigate(Request $request, int $bank_reconciliation): RedirectResponse
    {
        $data = $request->validate(['kind' => 'required|in:statement,book', 'item_id' => 'required|integer|min:1', 'note' => 'required|string|min:3|max:2000']);
        $this->service->investigate($bank_reconciliation, $data['kind'], (int) $data['item_id'], $data['note']);
        return back()->with('success', 'Investigation note recorded.');
    }

    public function match(Request $request, int $bank_reconciliation, int $line): RedirectResponse
    {
        $data = $request->validate(['book_item_id' => 'nullable|integer|min:1', 'note' => 'required|string|min:5|max:1000', 'lock_version' => 'required|integer|min:0']);
        $this->service->match($bank_reconciliation, $line, isset($data['book_item_id']) ? (int) $data['book_item_id'] : null, $data['note'], (int) $data['lock_version']);
        return back()->with('success', 'Match updated and recomputed.');
    }

    public function adjustment(Request $request, int $bank_reconciliation, int $line): RedirectResponse
    {
        $data = $request->validate(['posting_date' => 'required|date_format:Y-m-d']);
        $journal = $this->service->draftAdjustment($bank_reconciliation, $line, $data['posting_date']);
        return redirect()->route('accounting.journals.show', $journal)->with('success', 'Adjustment journal drafted. Submit it for approval and posting, then recompute the reconciliation.');
    }

    public function submit(Request $request, int $bank_reconciliation): RedirectResponse
    {
        $data = $request->validate(['lock_version' => 'required|integer|min:0']);
        $this->service->submit($bank_reconciliation, (int) $data['lock_version']);
        return back()->with('success', 'Submitted for independent approval.');
    }

    public function returnForCorrection(Request $request, int $bank_reconciliation): RedirectResponse
    {
        $data = $request->validate(['reason' => 'required|string|min:10|max:2000', 'lock_version' => 'required|integer|min:0']);
        $this->service->returnForCorrection($bank_reconciliation, $data['reason'], (int) $data['lock_version']);
        return back()->with('success', 'Returned to the preparer for correction.');
    }

    public function approve(Request $request, int $bank_reconciliation): RedirectResponse
    {
        $data = $request->validate(['lock_version' => 'required|integer|min:0']);
        $this->service->approve($bank_reconciliation, (int) $data['lock_version']);
        return back()->with('success', 'Bank reconciliation approved and locked.');
    }

    public function supersede(Request $request, int $bank_reconciliation): RedirectResponse
    {
        $data = $request->validate(['reason' => 'required|string|min:10|max:1000', 'statement_opening' => 'nullable|string|max:30', 'statement_closing' => 'nullable|string|max:30',
            'statement_lines' => 'required_without:statement_file|nullable|string|max:2000000',
            'statement_file' => 'required_without:statement_lines|nullable|file|max:4096|mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel']);
        [$text, $name] = $this->statement($request, $data);
        $id = $this->service->supersede($bank_reconciliation, $text, $name, array_filter(['statement_opening' => $data['statement_opening'] ?? null, 'statement_closing' => $data['statement_closing'] ?? null]), $data['reason']);
        return redirect()->route('accounting.bank-reconciliations.show', $id)->with('success', 'Superseding version prepared. The earlier version stays readable.');
    }

    public function export(int $bank_reconciliation): Response
    {
        $body = $this->service->export($bank_reconciliation);
        return response($body, 200, ['Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="bank-reconciliation-' . $bank_reconciliation . '.csv"', 'Cache-Control' => 'no-store']);
    }

    /** @return array{0:string,1:?string} */
    private function statement(Request $request, array $data): array
    {
        if ($request->hasFile('statement_file')) {
            $file = $request->file('statement_file');
            return [(string) file_get_contents($file->getRealPath()), $file->getClientOriginalName()];
        }
        return [(string) $data['statement_lines'], null];
    }
}
