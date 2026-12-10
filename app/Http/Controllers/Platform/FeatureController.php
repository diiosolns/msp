<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformFeatureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FeatureController extends Controller
{
    public function __construct(private readonly PlatformFeatureService $features) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['enabled', 'disabled'])],
        ]);
        return view('platform.features.index', [
            'features' => $this->features->paginate($filters),
            'stats' => $this->features->stats(),
        ]);
    }

    public function create(): View
    {
        return view('platform.features.form', ['feature' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $id = $this->features->create($this->validated($request));
        return redirect()->route('platform.features.show', $id)->with('success', 'Feature flag created.');
    }

    public function show(string|int $feature): View
    {
        return view('platform.features.show', [
            'feature' => $this->features->find($feature),
            'plans' => $this->features->plansUsing($feature),
        ]);
    }

    public function edit(string|int $feature): View
    {
        return view('platform.features.form', ['feature' => $this->features->find($feature)]);
    }

    public function update(Request $request, string|int $feature): RedirectResponse
    {
        $id = $this->features->id($feature);
        $this->features->update($id, $this->validated($request, $id));
        return redirect()->route('platform.features.show', $id)->with('success', 'Feature flag updated.');
    }

    public function destroy(Request $request, string|int $feature): RedirectResponse
    {
        $request->validate(['confirm_code' => ['required', 'string']]);
        $this->features->delete($feature, $request->string('confirm_code')->toString());
        return redirect()->route('platform.features.index')->with('success', 'Feature flag deleted.');
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code', ''))), 'enabled' => $request->boolean('enabled')]);
        return $request->validate([
            'code' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9][A-Za-z0-9_.-]*$/', Rule::unique('sys_feature_flags', 'code')->ignore($ignoreId)],
            'name' => ['required', 'string', 'max:255'],
            'enabled' => ['boolean'],
            'configuration' => ['nullable', 'string', 'json', 'max:65535'],
        ]);
    }
}
