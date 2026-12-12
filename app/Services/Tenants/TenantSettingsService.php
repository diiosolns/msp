<?php
namespace App\Services\Tenants;

use App\Models\Tenancy\TenantSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TenantSettingsService
{
    public function __construct(private readonly TenantManagementAccess $access) {}

    public function definitions(): array { return config('tenant_management.settings', []); }

    public function values(): array
    {
        $stored = TenantSetting::query()->where('tenant_id', $this->access->id())
            ->whereIn('setting_key', array_keys($this->definitions()))->get()->keyBy('setting_key');
        $out = [];
        foreach ($this->definitions() as $key => $definition) {
            $value = $stored->get($key)?->setting_value;
            $out[$key] = is_array($value) && array_key_exists('value', $value)
                ? $value['value'] : ($definition['default'] ?? \App\Support\TenantPolicy::installationDefault($key));
        }
        return $out;
    }

    public function save(array $values): void
    {
        $this->access->manage('settings');
        $this->access->transactional(['tenant_settings']);
        $definitions = $this->definitions();
        foreach ($values as $key => $value) {
            if (!array_key_exists($key, $definitions)) {
                throw ValidationException::withMessages(['settings' => "Unsupported setting: {$key}"]);
            }
        }
        DB::transaction(function () use ($values, $definitions) {
            foreach ($values as $key => $value) {
                $type = $definitions[$key]['type'] ?? 'text';
                if ($type === 'boolean') $value = filter_var($value, FILTER_VALIDATE_BOOLEAN);
                if ($type === 'integer') {
                    if (!preg_match('/^-?\d+$/', trim((string) $value))) {
                        throw ValidationException::withMessages(["settings.{$key}" => 'Enter a whole number.']);
                    }
                    $value = (int) $value;
                    if ($key === 'scheduler.run_as_user_id' && $value > 0 && !DB::table('tenant_users')->where('tenant_id', $this->access->id())
                        ->where('user_id', $value)->where('status', 'active')->exists()) {
                        throw ValidationException::withMessages(["settings.{$key}" => 'Choose an active staff member of this institution.']);
                    }
                    if ((isset($definitions[$key]['min']) && $value < $definitions[$key]['min'])
                        || (isset($definitions[$key]['max']) && $value > $definitions[$key]['max'])) {
                        throw ValidationException::withMessages(["settings.{$key}" => "Allowed range: {$definitions[$key]['min']}-{$definitions[$key]['max']}."]);
                    }
                }
                $record = TenantSetting::query()->where('tenant_id', $this->access->id())
                    ->where('setting_key', $key)->lockForUpdate()->first();
                $before = $record?->setting_value ?? null;
                if (!$record) $record = new TenantSetting();
                $record->tenant_id = $this->access->id();
                $record->setting_key = $key;
                $record->category = $definitions[$key]['category'] ?? 'general';
                $record->setting_value = ['value' => $value];
                $record->updated_by = auth()->id();
                $record->save();
                $this->access->audit('tenant.setting.updated', 'tenant_settings', (int) $record->id,
                    ['setting_key' => $key, 'value' => $before], ['setting_key' => $key, 'value' => $value]);
            }
        });
    }
}
