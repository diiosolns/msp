<?php

declare(strict_types=1);

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

final class ReportBranding
{
    public function __construct(private readonly ReportAccess $access) {}

    public function details(?int $branchId): array
    {
        $tenantId = $this->access->tenantId();
        $institution = Schema::hasTable('tenant_institutions')
            ? DB::table('tenant_institutions')->where('id', $tenantId)->first() : null;
        $branch = $branchId && Schema::hasTable('branch_offices')
            ? DB::table('branch_offices')->where('tenant_id', $tenantId)->where('id', $branchId)->first() : null;
        return [
            'institution' => $institution?->legal_name ?? $institution?->name ?? 'Institution',
            'institutionCode' => $institution?->code ?? null,
            'branch' => $branch?->name ?? $branch?->branch_name ?? null,
            'branchCode' => $branch?->code ?? $branch?->branch_code ?? null,
            'currency' => $institution?->currency_code ?? 'TZS',
            'logo' => $this->logo($branch, (array) config('reporting.branch_logo_fields', []))
                ?: $this->logo($institution, (array) config('reporting.institution_logo_fields', [])),
        ];
    }

    private function logo(?object $record, array $fields): ?string
    {
        if (!$record) return null;
        foreach ($fields as $field) {
            $path = $record->{$field} ?? null;
            if (!is_string($path) || $path === '' || preg_match('~^(?:https?://|data:|/|\\\\)~i', $path)
                || str_contains($path, '..')) continue;
            $path = preg_replace('~^storage/~', '', $path);
            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (!in_array($extension, ['png', 'jpg', 'jpeg'], true)) continue;
            $disk = Storage::disk('public');
            if (!$disk->exists($path) || $disk->size($path) > 2 * 1024 * 1024) continue;
            $bytes = $disk->get($path);
            $mime = $extension === 'png' ? 'image/png' : 'image/jpeg';
            return 'data:'.$mime.';base64,'.base64_encode($bytes);
        }
        return null;
    }
}
