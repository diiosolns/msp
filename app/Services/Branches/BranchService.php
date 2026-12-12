<?php
namespace App\Services\Branches;
use App\Models\Access\BranchOffice;
use App\Services\Support\BaseService;
use App\Services\Audit\AuditService;
class BranchService extends BaseService {
    public function __construct(\App\Support\Tenancy\TenantContext $tenantContext, private readonly AuditService $audit) { parent::__construct($tenantContext); }
    public function create(array $data): BranchOffice {
        return $this->transaction(function () use ($data) {
            app(\App\Services\Platform\PlanQuota::class)->assertCanAdd($this->tenantId(), 'branches');
            $record=BranchOffice::query()->create(array_merge(['tenant_id' => $this->tenantId(),], $data));
            $this->audit->record('branchoffice.created',$record,[], $record->getAttributes());
            return $record->fresh();
        });
    }
    public function update(BranchOffice $record,array $data): BranchOffice {
        return $this->transaction(function () use ($record,$data) {
            $before=$record->getOriginal(); $record->fill($data)->save();
            $this->audit->record('branchoffice.updated',$record,$before,$record->getAttributes());
            return $record->fresh();
        });
    }
    public function delete(BranchOffice $record): void {
        $this->transaction(function () use ($record) { $this->audit->record('branchoffice.deleted',$record,$record->getAttributes(),[]); $record->delete(); });
    }
}
