<?php
namespace App\Services\Tenants;

use App\Models\Tenancy\TenantNumberSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TenantNumberSequenceService
{
    public function __construct(private readonly TenantManagementAccess $access) {}

    public function find(int $id): TenantNumberSequence
    {
        return TenantNumberSequence::query()->where('tenant_id', $this->access->id())->whereKey($id)->firstOrFail();
    }

    public function save(array $data, ?int $id = null): TenantNumberSequence
    {
        $this->access->manage('sequences', $id ? 'update' : 'create');
        $this->access->transactional(['tenant_number_sequences']);
        return DB::transaction(function () use ($data, $id) {
            $record = $id ? TenantNumberSequence::query()->where('tenant_id', $this->access->id())
                ->whereKey($id)->lockForUpdate()->firstOrFail() : new TenantNumberSequence();
            if ($id && ($record->entity_type !== $data['entity_type'] || (int) $record->year !== (int) $data['year'])) {
                throw ValidationException::withMessages(['entity_type' => 'Entity type and year cannot be changed after creation.']);
            }
            $duplicate = TenantNumberSequence::query()->where('tenant_id', $this->access->id())
                ->where('entity_type', $data['entity_type'])->where('year', $data['year']);
            if ($id) $duplicate->where('id', '!=', $id);
            if ($duplicate->exists()) throw ValidationException::withMessages(['entity_type' => 'A sequence for this entity and year already exists.']);
            if ($id && (int) $data['next_number'] < (int) $record->next_number) {
                throw ValidationException::withMessages(['next_number' => 'The next number cannot be decreased.']);
            }
            $before = $record->exists ? $record->only(['entity_type','prefix','year','padding','next_number']) : [];
            $record->fill($data);
            $record->tenant_id = $this->access->id();
            $record->save();
            $this->access->audit($id ? 'tenant.sequence.updated' : 'tenant.sequence.created',
                'tenant_number_sequences', (int) $record->id, $before,
                $record->only(['entity_type','prefix','year','padding','next_number']));
            return $record->fresh();
        });
    }

    /** Reserve the next number for the active institution; see ReferenceNumberGenerator. */
    public function next(string $entityType, ?int $year = null): string
    {
        return app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next($this->access->id(), $entityType,
            $year ? \Illuminate\Support\Carbon::create($year, 1, 1) : null);
    }
}
