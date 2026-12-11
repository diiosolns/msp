<?php
namespace App\Services\Tenants;

use App\Models\Tenancy\TenantKycRequirement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TenantKycRequirementService
{
    public function __construct(private readonly TenantManagementAccess $access) {}

    public function find(int $id): TenantKycRequirement
    {
        return TenantKycRequirement::query()->where('tenant_id', $this->access->id())->whereKey($id)->firstOrFail();
    }

    public function save(array $data, ?int $id = null): TenantKycRequirement
    {
        $this->access->manage('kyc', $id ? 'update' : 'create');
        $this->access->transactional(['tenant_kyc_requirements']);
        return DB::transaction(function () use ($data, $id) {
            $record = $id ? TenantKycRequirement::query()->where('tenant_id', $this->access->id())
                ->whereKey($id)->lockForUpdate()->firstOrFail() : new TenantKycRequirement();
            $duplicate = TenantKycRequirement::query()->where('tenant_id', $this->access->id())
                ->where('document_type', $data['document_type']);
            if ($id) $duplicate->where('id', '!=', $id);
            if ($duplicate->exists()) throw ValidationException::withMessages(['document_type' => 'This document requirement already exists.']);
            $before = $record->exists ? $record->only(['document_type','is_required','expiry_required','validation_rules']) : [];
            $record->fill($data);
            $record->tenant_id = $this->access->id();
            $record->save();
            $this->access->audit($id ? 'tenant.kyc.updated' : 'tenant.kyc.created', 'tenant_kyc_requirements',
                (int) $record->id, $before, $record->only(['document_type','is_required','expiry_required','validation_rules']));
            return $record->fresh();
        });
    }
}
