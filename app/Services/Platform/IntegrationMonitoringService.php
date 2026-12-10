<?php
namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class IntegrationMonitoringService
{
    public function browse(array $filters)
    {
        $query = DB::table('tenant_integrations as i')
            ->leftJoin('tenant_institutions as t', 't.id', '=', 'i.tenant_id')
            ->select('i.id', 'i.tenant_id', 'i.provider', 'i.integration_type', 'i.display_name', 'i.status', 'i.last_synced_at', 'i.updated_at', 't.legal_name');
        if (!empty($filters['status'])) $query->where('i.status', $filters['status']);
        if (!empty($filters['type'])) $query->where('i.integration_type', $filters['type']);
        if (!empty($filters['search'])) {
            $term = '%' . $filters['search'] . '%';
            $query->where(function ($q) use ($term) {
                $q->where('i.provider', 'like', $term)->orWhere('i.display_name', 'like', $term)
                  ->orWhere('t.legal_name', 'like', $term);
            });
        }
        return $query->orderByDesc('i.id')->paginate(20)->withQueryString();
    }

    public function summary(): array
    {
        return [
            'total' => DB::table('tenant_integrations')->count(),
            'active' => DB::table('tenant_integrations')->where('status', 'active')->count(),
            'disabled' => DB::table('tenant_integrations')->where('status', 'disabled')->count(),
            'stale' => DB::table('tenant_integrations')->where('status', 'active')
                ->whereNotNull('last_synced_at')->where('last_synced_at', '<', now()->subDays(7))->count(),
        ];
    }

    public function changeStatus(int $id, string $status): void
    {
        if (!in_array($status, ['active', 'disabled'], true)) {
            throw ValidationException::withMessages(['status' => 'Unsupported integration status.']);
        }
        $changed = DB::table('tenant_integrations')->where('id', $id)
            ->update(['status' => $status, 'updated_at' => now()]);
        if (!$changed && !DB::table('tenant_integrations')->where('id', $id)->exists()) abort(404);
    }
}
