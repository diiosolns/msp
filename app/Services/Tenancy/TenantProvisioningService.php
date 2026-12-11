<?php
namespace App\Services\Tenancy;
use App\Models\Tenancy\{TenantInstitution,TenantSetting,SubSubscription};
use App\Models\Access\BranchOffice;
use Illuminate\Support\Facades\DB;
class TenantProvisioningService {
    public function provision(array $data): TenantInstitution {
        return DB::transaction(function() use($data){
            $tenant=TenantInstitution::query()->create($data['tenant']);
            BranchOffice::query()->create(['tenant_id'=>$tenant->id,'code'=>'HQ','name'=>'Head Office','status'=>'active']);
            foreach(['currency'=>'TZS','timezone'=>'Africa/Dar_es_Salaam','locale'=>'en'] as $key=>$value)
                TenantSetting::query()->create(['tenant_id'=>$tenant->id,'setting_key'=>$key,'setting_value'=>$value]);
            if(!empty($data['plan_id'])) SubSubscription::query()->create(['tenant_id'=>$tenant->id,'plan_id'=>$data['plan_id'],'status'=>'active','starts_at'=>now()]);
            app(\App\Services\Access\TenantRoleProvisioner::class)->provision((int) $tenant->id);
            return $tenant->fresh();
        });
    }
}
