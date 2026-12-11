<?php
namespace App\Services\Tenants;

use App\Models\Tenancy\TenantIntegration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TenantIntegrationService
{
    public function __construct(private readonly TenantManagementAccess $access) {}

    public function find(int $id): TenantIntegration
    {
        return TenantIntegration::query()->where('tenant_id', $this->access->id())->whereKey($id)->firstOrFail();
    }

    public function save(array $data, ?int $id = null): TenantIntegration
    {
        $this->access->manage('integrations', $id ? 'update' : 'create');
        $this->access->transactional(['tenant_integrations']);
        return DB::transaction(function () use ($data, $id) {
            $record = $id ? TenantIntegration::query()->where('tenant_id', $this->access->id())
                ->whereKey($id)->lockForUpdate()->firstOrFail() : new TenantIntegration();
            $before = $record->exists ? $record->only(['provider','integration_type','display_name','status']) : [];
            if (!$id) {
                $record->tenant_id = $this->access->id();
                $record->provider = $data['provider'];
                $record->integration_type = $data['integration_type'];
            }
            $record->display_name = $data['display_name'] ?? null;
            $record->status = $data['status'];
            $record->configuration = $data['configuration'] ?? [];
            if (!empty($data['credentials'])) {
                // Never return, log, or audit plaintext credentials.
                $record->encrypted_credentials = Crypt::encryptString($data['credentials']);
            }
            $record->save();
            $this->access->audit($id ? 'tenant.integration.updated' : 'tenant.integration.created',
                'tenant_integrations', (int) $record->id, $before,
                $record->only(['provider','integration_type','display_name','status']));
            return $record->fresh();
        });
    }
}
