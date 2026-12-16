<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformPlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function __construct(private readonly PlatformPlanService $plans) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'cycle' => ['nullable', 'string', 'max:255'],
        ]);
        return view('platform.plans.index', [
            'plans' => $this->plans->paginate($filters),
            'cycles' => DB::table('sub_plans')->distinct()->orderBy('billing_cycle')->pluck('billing_cycle'),
            'stats' => $this->plans->stats(),
        ]);
    }

    public function create(): View
    {
        return view('platform.plans.form', ['plan' => null, 'featureFlags' => $this->plans->availableFeatures()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $id = $this->plans->create($this->validated($request));
        return redirect()->route('platform.plans.show', $id)->with('success', 'Subscription plan created successfully.');
    }

    public function show(string|int $plan): View
    {
        return view('platform.plans.show', [
            'plan' => $this->plans->find($plan),
            'featureFlags' => $this->plans->allFeatures(),
        ]);
    }

    public function edit(string|int $plan): View
    {
        return view('platform.plans.form', [
            'plan' => $this->plans->find($plan),
            'featureFlags' => $this->plans->availableFeatures(),
        ]);
    }

    public function update(Request $request, string|int $plan): RedirectResponse
    {
        $id = $this->plans->id($plan);
        $this->plans->update($id, $this->validated($request, $id));
        return redirect()->route('platform.plans.show', $id)->with('success', 'Subscription plan updated successfully.');
    }

    public function destroy(Request $request, string|int $plan): RedirectResponse
    {
        $request->validate(['confirm_code' => ['required', 'string']]);
        $this->plans->delete($plan, $request->string('confirm_code')->toString());
        return redirect()->route('platform.plans.index')->with('success', 'Subscription plan deleted.');
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        // Normalize absent checkboxes to false and absent multi-select to an empty list.
        $request->merge(['code' => strtoupper(trim((string) $request->input('code', ''))), 'currency_code' => strtoupper(trim((string) $request->input('currency_code', ''))), 'is_active' => $request->boolean('is_active'), 'features' => $request->input('features', [])]);
        $codes = $this->plans->availableFeatures()->pluck('code')->all();
        return $request->validate([
            'code' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9][A-Za-z0-9_.-]*$/', Rule::unique('sub_plans', 'code')->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['required', 'numeric', 'min:0', 'decimal:0,4', 'max:9999999999999999.9999'],
            'currency_code' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/', \App\Support\FormOptions::currencyRule($ignoreId ? \Illuminate\Support\Facades\DB::table('sub_plans')->where('id', $ignoreId)->value('currency_code') : null)],
            'billing_cycle' => ['required', Rule::in(['monthly', 'quarterly', 'semiannual', 'annual', 'one_time'])],
            'max_branches' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'max_users' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'max_clients' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'features' => ['array'],
            'features.*' => ['required', 'string', 'distinct', Rule::in($codes)],
            'is_active' => ['boolean'],
        ]);
    }
}
