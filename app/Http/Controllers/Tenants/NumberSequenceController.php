<?php
namespace App\Http\Controllers\Tenants;

use App\Http\Controllers\Controller;
use App\Models\Tenancy\TenantNumberSequence;
use App\Services\Tenants\TenantManagementAccess;
use App\Services\Tenants\TenantNumberSequenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NumberSequenceController extends Controller
{
    public function __construct(private readonly TenantManagementAccess $access,
        private readonly TenantNumberSequenceService $service) {}

    public function index(Request $request): View
    {
        $this->access->view('sequences');
        $query = TenantNumberSequence::query()->where('tenant_id', $this->access->id());
        if ($request->filled('q')) $query->where('entity_type', 'like', '%' . $request->input('q') . '%');
        $sequences = $query->orderBy('entity_type')->orderByDesc('year')->paginate(20)->withQueryString();
        return view('tenants.number-sequences.index', compact('sequences'));
    }

    public function show(string|int $number_sequence): View
    {
        $this->access->view('sequences');
        $record = $this->service->find(TenantManagementAccess::routeId($number_sequence));
        return view('tenants.number-sequences.show', compact('record'));
    }

    public function create(): View
    {
        $this->access->manage('sequences', 'create');
        $record = null;
        return view('tenants.number-sequences.form', compact('record'));
    }

    public function store(Request $request): RedirectResponse
    {
        $record = $this->service->save($this->validated($request));
        return redirect()->route('tenant.number-sequences.show', $record->id)->with('success', 'Number sequence created.');
    }

    public function edit(string|int $number_sequence): View
    {
        $this->access->manage('sequences');
        $record = $this->service->find(TenantManagementAccess::routeId($number_sequence));
        return view('tenants.number-sequences.form', compact('record'));
    }

    public function update(Request $request, string|int $number_sequence): RedirectResponse
    {
        $record = $this->service->save($this->validated($request), TenantManagementAccess::routeId($number_sequence));
        return redirect()->route('tenant.number-sequences.show', $record->id)->with('success', 'Number sequence updated.');
    }

    private function validated(Request $request): array
    {
        $this->access->manage('sequences');
        return $request->validate([
            'entity_type' => ['required','string','max:100','regex:/^[a-zA-Z0-9._-]+$/', \App\Support\FormOptions::rule(\App\Support\FormOptions::numberSequenceEntities(),
                ($id = $request->route('number_sequence')) ? \Illuminate\Support\Facades\DB::table('tenant_number_sequences')->where('id', TenantManagementAccess::routeId($id))->value('entity_type') : null)],
            'prefix' => ['nullable','string','max:40','regex:/^[a-zA-Z0-9._\/-]+$/'],
            'year' => ['required','integer','between:0,9999'],
            'next_number' => ['required','integer','min:1','max:9223372036854775806'],
            'padding' => ['required','integer','between:0,18'],
        ]);
    }
}
