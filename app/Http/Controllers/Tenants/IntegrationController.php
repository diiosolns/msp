<?php
namespace App\Http\Controllers\Tenants;

use App\Http\Controllers\Controller;
use App\Models\Tenancy\TenantIntegration;
use App\Services\Tenants\TenantIntegrationService;
use App\Services\Tenants\TenantManagementAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IntegrationController extends Controller
{
    public function __construct(private readonly TenantManagementAccess $access,
        private readonly TenantIntegrationService $service) {}

    public function index(Request $request): View
    {
        $this->access->view('integrations');
        $query = TenantIntegration::query()->where('tenant_id', $this->access->id());
        if ($request->filled('q')) $query->where(function ($q) use ($request) {
            $term = '%' . $request->input('q') . '%';
            $q->where('provider', 'like', $term)->orWhere('display_name', 'like', $term);
        });
        if ($request->filled('status')) $query->where('status', $request->input('status'));
        $integrations = $query->orderByDesc('id')->paginate(20)->withQueryString();
        return view('tenants.integrations.index', compact('integrations'));
    }

    public function show(string|int $integration): View
    {
        $this->access->view('integrations');
        $record = $this->service->find(TenantManagementAccess::routeId($integration));
        return view('tenants.integrations.show', compact('record'));
    }

    public function create(): View
    {
        $this->access->manage('integrations', 'create');
        $record = null;
        return view('tenants.integrations.form', compact('record'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);
        $record = $this->service->save($data);
        return redirect()->route('tenant.integrations.show', $record->id)->with('success', 'Integration saved.');
    }

    public function edit(string|int $integration): View
    {
        $this->access->manage('integrations');
        $record = $this->service->find(TenantManagementAccess::routeId($integration));
        return view('tenants.integrations.form', compact('record'));
    }

    public function update(Request $request, string|int $integration): RedirectResponse
    {
        $id = TenantManagementAccess::routeId($integration);
        $data = $this->validated($request, false);
        $record = $this->service->save($data, $id);
        return redirect()->route('tenant.integrations.show', $record->id)->with('success', 'Integration updated.');
    }

    private function validated(Request $request, bool $creating): array
    {
        $this->access->manage('integrations');
        $rules = [
            'display_name' => ['nullable','string','max:255'],
            'status' => ['required','in:inactive,active,disabled,pending'],
            'configuration_json' => ['nullable','string','max:20000'],
            'credentials' => ['nullable','string','max:20000'],
            'clearing_gl_account_id' => ['nullable','integer', \Illuminate\Validation\Rule::exists('acc_chart_of_accounts', 'id')
                ->where('tenant_id', app(\App\Support\TenantAccess::class)->id())->where('account_type', 'asset')],
        ];
        if ($creating) {
            // Provider and type come from FormOptions (providers are configurable: platform setting options.integration_providers).
            $rules['provider'] = ['required','string','max:255','regex:/^[a-zA-Z0-9._-]+$/', \App\Support\FormOptions::rule(\App\Support\FormOptions::integrationProviders())];
            $rules['integration_type'] = ['required','string','max:255','regex:/^[a-zA-Z0-9._-]+$/', \App\Support\FormOptions::rule(\App\Support\FormOptions::integrationTypes())];
        }
        $data = $request->validate($rules);
        $raw = trim((string) ($data['configuration_json'] ?? ''));
        $configuration = $raw === '' ? [] : json_decode($raw, true);
        if (!is_array($configuration) || array_is_list($configuration) && $configuration !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages(['configuration_json' => 'Enter a JSON object, e.g. {"endpoint":"https://example.com"}.']);
        }
        unset($data['configuration_json']);
        if ($request->has('clearing_gl_account_id')) {
            unset($configuration['clearing_gl_account_id']);
            if (!empty($data['clearing_gl_account_id'])) $configuration['clearing_gl_account_id'] = (int) $data['clearing_gl_account_id'];
        }
        unset($data['clearing_gl_account_id']);
        $data['configuration'] = $configuration;
        return $data;
    }
}
