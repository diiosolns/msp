<?php

declare(strict_types=1);

namespace App\Services\Tenants;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;

/**
 * Decision D-39 (decided, Phase 9D): the theme panel is restricted to the institution's branding. An administrator
 * with tenant.settings.update chooses the accent colour, font, base palette and corner radius once for the whole
 * institution (tenant_settings branding.*); everyone in the institution sees them. Layout options (navigation
 * position, container width, sticky navbar, sidebar folding) are fixed by the product. Light/dark mode stays a
 * personal choice (navbar toggle). Platform pages use the standard look.
 */
final class InstitutionBranding
{
    public const OPTIONS = [
        'primary' => ['blue', 'azure', 'indigo', 'purple', 'pink', 'red', 'orange', 'yellow', 'lime', 'green', 'teal', 'cyan'],
        'font' => ['sans-serif', 'serif', 'monospace'],
        'base' => ['slate', 'gray', 'zinc', 'neutral', 'stone'],
        'radius' => ['0', '0.5', '1', '1.5', '2'],
    ];
    public const DEFAULTS = ['primary' => 'blue', 'font' => 'sans-serif', 'base' => 'neutral', 'radius' => '1'];

    public function __construct(private readonly TenantManagementAccess $access) {}

    /** @return array{primary:string,font:string,base:string,radius:string} */
    public static function for(?int $tenantId): array
    {
        if (!$tenantId) return self::DEFAULTS;
        $rows = DB::table('tenant_settings')->where('tenant_id', $tenantId)->where('setting_key', 'like', 'branding.%')->pluck('setting_value', 'setting_key');
        $out = self::DEFAULTS;
        foreach (self::OPTIONS as $key => $allowed) {
            $value = json_decode((string) ($rows['branding.' . $key] ?? ''), true)['value'] ?? null;
            if (is_string($value) && in_array($value, $allowed, true)) $out[$key] = $value;
        }
        return $out;
    }

    /** data-bs-* attributes for <html>; defaults are left out, as the Tabler stylesheet expects. */
    public static function attributes(?int $tenantId): string
    {
        $map = ['primary' => 'theme-primary', 'font' => 'theme-font', 'base' => 'theme-base', 'radius' => 'theme-radius'];
        $parts = [];
        foreach (self::for($tenantId) as $key => $value) {
            if ($value !== self::DEFAULTS[$key]) $parts[] = 'data-bs-' . $map[$key] . '="' . e($value) . '"';
        }
        return implode(' ', $parts);
    }

    public function save(array $input): void
    {
        $this->access->manage('settings');
        $tenantId = $this->access->id();
        $rules = [];
        foreach (self::OPTIONS as $key => $allowed) $rules[$key] = ['required', 'string', Rule::in($allowed)];
        $data = Validator::make($input, $rules)->validate();
        $this->access->transactional(['tenant_settings']);
        DB::transaction(function () use ($tenantId, $data) {
            $before = self::for($tenantId);
            foreach ($data as $key => $value) {
                DB::table('tenant_settings')->upsert([['tenant_id' => $tenantId, 'setting_key' => 'branding.' . $key,
                    'setting_value' => json_encode(['value' => $value]), 'category' => 'branding', 'updated_by' => auth()->id(),
                    'created_at' => now(), 'updated_at' => now()]], ['tenant_id', 'setting_key'], ['setting_value', 'category', 'updated_by', 'updated_at']);
            }
            $this->access->audit('tenant.branding.updated', 'tenant_institutions', $tenantId, $before, self::for($tenantId));
        });
    }
}
