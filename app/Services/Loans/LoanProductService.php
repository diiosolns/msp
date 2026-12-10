<?php
namespace App\Services\Loans;
use App\Models\Loans\LoanProduct;
use App\Services\Support\BaseService;
use App\Services\Audit\AuditService;
class LoanProductService extends BaseService {
    public function __construct(\App\Support\Tenancy\TenantContext $tenantContext, private readonly AuditService $audit) { parent::__construct($tenantContext); }
    public function create(array $data): LoanProduct {
        return $this->transaction(function () use ($data) {
            $record=LoanProduct::query()->create(array_merge(['tenant_id' => $this->tenantId(),], $data));
            $this->audit->record('loanproduct.created',$record,[], $record->getAttributes());
            return $record->fresh();
        });
    }
    public function update(LoanProduct $record,array $data): LoanProduct {
        return $this->transaction(function () use ($record,$data) {
            $before=$record->getOriginal(); $record->fill($data)->save();
            $this->audit->record('loanproduct.updated',$record,$before,$record->getAttributes());
            return $record->fresh();
        });
    }
    public function delete(LoanProduct $record): void {
        $this->transaction(function () use ($record) { $this->audit->record('loanproduct.deleted',$record,$record->getAttributes(),[]); $record->delete(); });
    }
}
