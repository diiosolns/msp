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

    /** Decision D-39 (Phase 9D): institution-wide branding from the theme panel. */
    public function updateBranding(Request $request, \App\Services\Tenants\InstitutionBranding $branding): RedirectResponse
    {
        $branding->save($request->only(array_keys(\App\Services\Tenants\InstitutionBranding::OPTIONS)));
        return back()->with('success', 'Institution branding saved. Everyone in the institution now sees it.');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $this->access->manage('settings');
        $definitions = $this->settingsService->definitions();
        $submitted = $request->input('settings', []);
        if (!is_array($submitted) || array_diff(array_keys($submitted), array_keys($definitions))) {
            throw ValidationException::withMessages(['settings' => 'Unknown or invalid institution setting.']);
        }
        // V1-D89: each setting is checked against its own definition (range and label) and every error is reported
        // under settings.<key>, so the screen can show it beside the field; previously every integer was capped at
        // 3650 and the message read "The value field ...".
        $values = [];
        $errors = [];
        foreach ($definitions as $key => $definition) {
            $type = $definition['type'] ?? 'text';
            $rule = match ($type) {
                'boolean' => ['required','boolean'],
                'integer' => ['required','integer','between:'.($definition['min'] ?? 0).','.($definition['max'] ?? 3650)],
                default => ['nullable','string','max:255'],
            };
            $validator = Validator::make(['value' => $submitted[$key] ?? null], ['value' => $rule], [], ['value' => $definition['label'] ?? $key]);
            if ($validator->fails()) {
                $errors['settings.'.$key] = $validator->errors()->first('value');
                continue;
            }
            $values[$key] = $validator->validated()['value'] ?? null;
        }
        if ($errors !== []) throw ValidationException::withMessages($errors);
        $this->settingsService->save($values);
        return redirect()->route('tenant.settings.index')->with('success', 'Settings saved.');
    }
}
