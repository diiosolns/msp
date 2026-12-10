<?php

declare(strict_types=1);

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Persists export metadata in the EXISTING report_exports table (not report_downloads). */
final class ReportExportStore
{
    public function __construct(private readonly ReportAccess $access) {}

    public function recordCompleted(string $type, string $format, array $filters, int $rowCount, string $path): void
    {
        if (!Schema::hasTable('report_exports')) {
            throw new \RuntimeException('The existing report_exports table is missing.');
        }
        // tenant_id is nullable in some installations; tenant reports always use a real ID.
        $metadata = $filters + ['format' => $format, 'row_count' => $rowCount];
        DB::table('report_exports')->insert([
            'tenant_id' => $this->access->tenantId(),
            'report_type' => $type,
            'filters' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'requested_by' => $this->access->userId(),
            'status' => 'completed',
            'file_path' => $path,
            'expires_at' => now()->addDays((int) config('reporting.export_retention_days', 7)),
            'completed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function isSafePath(string $path, int $tenantId): bool
    {
        if ($tenantId <= 0 || str_contains($path, '..') || str_contains($path, "\\") || str_contains($path, "\0")) {
            return false;
        }
        return (bool) preg_match('~^reports/tenant-'.preg_quote((string) $tenantId, '~').
            '/[0-9]{4}/[0-9]{2}/[A-Za-z0-9]{32}\.(csv|xlsx|pdf)$~D', $path);
    }
}
