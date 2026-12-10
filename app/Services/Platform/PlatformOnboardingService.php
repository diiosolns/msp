<?php
namespace App\Services\Platform;

use Illuminate\Support\Facades\DB;

class PlatformOnboardingService
{
    public function readiness(object $tenant): array
    {
        $checks = [
            'Legal name and registration' => filled($tenant->legal_name) && filled($tenant->registration_number),
            'Institution contact' => filled($tenant->email) && filled($tenant->phone),
            'Institution licence' => filled($tenant->license_number) && (!$tenant->license_expiry || $tenant->license_expiry >= now()->toDateString()),
            'Primary domain configured' => DB::table('tenant_domains')->where('tenant_id',$tenant->id)->where('is_primary',true)->exists(),
            'Primary domain verified' => DB::table('tenant_domains')->where('tenant_id',$tenant->id)->where('is_primary',true)->whereNotNull('verified_at')->exists(),
            'KYC requirements configured' => DB::table('tenant_kyc_requirements')->where('tenant_id',$tenant->id)->exists(),
        ];
        return ['checks'=>$checks,'completed'=>count(array_filter($checks)),'total'=>count($checks),
            'percentage'=>(int) round(100 * count(array_filter($checks)) / count($checks))];
    }
}
