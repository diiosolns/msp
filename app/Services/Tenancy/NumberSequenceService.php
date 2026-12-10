<?php
namespace App\Services\Tenancy;
use App\Models\Tenancy\TenantNumberSequence;
use App\Services\Support\BaseService;
class NumberSequenceService extends BaseService {
    public function next(string $key, ?int $branchId=null): string {
        return $this->transaction(function() use($key,$branchId) {
            $seq=TenantNumberSequence::query()->lockForUpdate()->firstOrCreate(
                ['tenant_id'=>$this->tenantId(),'branch_id'=>$branchId,'sequence_key'=>$key],
                ['prefix'=>strtoupper(substr($key,0,3)),'next_number'=>1,'padding'=>6]
            );
            $number=(int)$seq->next_number;
            $seq->increment('next_number');
            return ($seq->prefix ?? '').str_pad((string)$number,(int)($seq->padding ?? 6),'0',STR_PAD_LEFT);
        });
    }
}
