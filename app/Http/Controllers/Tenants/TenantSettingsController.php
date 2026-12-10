<?php
namespace App\Http\Controllers\Tenants;

use App\Http\Controllers\Controller;
use App\Models\Tenancy\TenantDomain;
use App\Services\Tenants\InstitutionProfileService;
use App\Services\Tenants\TenantManagementAccess;
use App\Services\Tenants\TenantSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TenantSettingsController extends Controller
{
    public function __construct(private readonly TenantManagementAccess $access,
        private readonly InstitutionProfileService $profileService,
        private readonly TenantSettingsService $settingsService) {}

    public function profile(): View
    {
        $this->access->view('profile');
        $institution = $this->profileService->current();
        $domains = TenantDomain::query()->where('tenant_id', $this->access->id())
            ->orderByDesc('is_primary')->get();
        return view('tenants.settings.profile', compact('institution', 'domains'));
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $this->access->manage('profile');
        $data = $request->validate([
            'trading_name' => ['nullable','string','max:255'],
            'email' => ['required','email','max:255'],
            'phone' => ['nullable','string','max:60'],
            'address' => ['nullable','string','max:2000'],
            'timezone' => ['required','timezone'],
            'logo' => ['nullable','image','mimes:png,jpg,jpeg,webp','max:2048'],
        ]);
        $logo = $request->file('logo');
        unset($data['logo']);
        $this->profileService->update($data, $logo);
        return redirect()->route('tenant.settings.profile')->with('success', 'Institution profile updated.');
    }

    public function index(): View
    {
        $this->access->view('settings');
        $definitions = $this->settingsService->definitions();
        $values = $this->settingsService->values();
        return view('tenants.settings.index', compact('definitions', 'values'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $this->access->manage('settings');
        $definitions = $this->settingsService->definitions();
        $submitted = $request->input('settings', []);
        if (!is_array($submitted) || array_diff(array_keys($submitted), array_keys($definitions))) {
            throw ValidationException::withMessages(['settings' => 'Unknown or invalid institution setting.']);
        }
        $values = [];
        foreach ($definitions as $key => $definition) {
            $type = $definition['type'] ?? 'text';
            $rule = match ($type) {
                'boolean' => ['required','boolean'],
                'integer' => ['required','integer','between:0,3650'],
                default => ['nullable','string','max:255'],
            };
            $values[$key] = Validator::make(['value' => $submitted[$key] ?? null], ['value' => $rule])->validate()['value'] ?? null;
        }
        $this->settingsService->save($values);
        return redirect()->route('tenant.settings.index')->with('success', 'Settings saved.');
    }
}
