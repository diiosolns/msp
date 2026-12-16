<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\Payments\PayTransaction;
use App\Services\Settlement\SettlementService;
use App\Services\Settlement\SettlementSources;
use App\Support\TenantAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Payments > Settlements: the visible pending / reconciliation state between external settlement and the ledger. */
class SettlementController extends Controller
{
    public function __construct(private readonly SettlementService $service, private readonly TenantAccess $access) {}

    public function index(Request $request): View
    {
        $this->access->manage('payments.settlements.view');
        $f = $request->validate(['status' => 'nullable|string|max:40', 'source_type' => 'nullable|string|max:40', 'per_page' => 'nullable|in:10,25,50,100']);
        $q = PayTransaction::query()->where('tenant_id', $this->access->id())->whereNotNull('settlement_status')
            ->whereIn('branch_id', $this->access->branchIdsFor('payments.settlements.view'));
        if (!empty($f['status'])) $q->where('settlement_status', $f['status']);
        if (!empty($f['source_type'])) $q->where('source_type', $f['source_type']);
        $counts = (clone $q)->reorder()->selectRaw('settlement_status, COUNT(*) AS c')->groupBy('settlement_status')->pluck('c', 'settlement_status');
        $records = $q->orderByDesc('id')->paginate((int) ($f['per_page'] ?? 25))->withQueryString();
        return view('payments.settlements.index', compact('records', 'counts', 'f'));
    }

    public function create(Request $request): View
    {
        $this->access->manage('payments.settlements.create');
        $tenant = $this->access->id();
        $branches = $this->access->branchIdsFor('payments.settlements.create');
        return view('payments.settlements.create', [
            'types' => SettlementSources::types(),
            'methods' => DB::table('pay_methods')->where('tenant_id', $tenant)->where('enabled', 1)->orderBy('name')->get(['id', 'name', 'method_type']),
            'cashboxes' => DB::table('acc_cashboxes')->where('tenant_id', $tenant)->whereIn('branch_id', $branches)->where('status', 'active')->orderBy('name')->get(['id', 'name', 'branch_id']),
            'banks' => DB::table('acc_bank_accounts')->where('tenant_id', $tenant)->whereIn('branch_id', $branches)->where('status', 'active')->orderBy('account_name')->get(['id', 'account_name', 'currency_code', 'branch_id']),
            'integrations' => DB::table('tenant_integrations')->where('tenant_id', $tenant)->where('status', 'active')->orderBy('provider')->get(['id', 'provider', 'display_name']),
            'source_type' => $request->query('source_type'), 'source_id' => $request->query('source_id'),
            'candidates' => app(SettlementSources::class)->candidates($branches),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'source_type' => ['required', Rule::in(SettlementSources::types())], 'source_id' => 'required|integer|min:1',
            'method_id' => 'required|integer|min:1', 'cashbox_id' => 'nullable|integer|min:1',
            'bank_account_id' => 'nullable|integer|min:1', 'integration_id' => 'nullable|integer|min:1',
        ]);
        $payment = $this->service->open($data['source_type'], (int) $data['source_id'], $data);
        return redirect()->route('payments.settlements.show', $payment->id)->with('success', 'Settlement opened. It stays pending until independent evidence is confirmed.');
    }

    public function show(int $settlement): View
    {
        $record = $this->service->find($settlement);
        $journal = $record->journal_entry_id ? DB::table('acc_journal_entries')->where('tenant_id', $this->access->id())->where('id', $record->journal_entry_id)->first() : null;
        $method = DB::table('pay_methods')->where('tenant_id', $this->access->id())->where('id', $record->method_id)->first();
        $policy = $method ? config('settlement.channels.' . $method->method_type) : null;
        $checks = $this->service->integrity($record);
        $branch = (int) $record->branch_id;
        $can = [
            'record' => $this->access->canManage('payments.settlements.create', $branch),
            'confirm' => $this->access->canManage('payments.settlements.confirm', $branch),
            'journal' => $this->access->canManage('accounting.journals.create', $branch),
        ];
        return view('payments.settlements.show', compact('record', 'journal', 'method', 'policy', 'checks', 'can'));
    }

    public function evidence(Request $request, int $settlement): RedirectResponse
    {
        $data = $request->validate(['reference' => 'required|string|min:3|max:191']);
        $this->service->recordEvidence($settlement, $data);
        return back()->with('success', 'Evidence recorded. A different user must confirm it.');
    }

    public function confirm(Request $request, int $settlement): RedirectResponse
    {
        $data = $request->validate(['reference' => 'required|string|max:191', 'amount' => 'required|string|max:30']);
        $this->service->confirmEvidence($settlement, $data);
        return back()->with('success', 'Evidence confirmed. Prepare the settlement journal next.');
    }

    public function journal(Request $request, int $settlement): RedirectResponse
    {
        $data = $request->validate(['posting_date' => 'required|date_format:Y-m-d']);
        $journal = $this->service->prepareJournal($settlement, $data['posting_date']);
        return redirect()->route('accounting.journals.show', $journal)->with('success', 'Settlement journal drafted from the GL mapping. Submit it for approval and posting.');
    }

    public function resolve(Request $request, int $settlement): RedirectResponse
    {
        $data = $request->validate(['note' => 'required|string|min:10|max:2000']);
        $this->service->resolve($settlement, $data['note']);
        return back()->with('success', 'Investigation resolved; the settlement continues from its last confirmed step.');
    }

    public function complete(int $settlement): RedirectResponse
    {
        $this->service->find($settlement);
        $this->service->complete($settlement);
        return back()->with('success', 'The business record was completed from the posted settlement.');
    }
}
