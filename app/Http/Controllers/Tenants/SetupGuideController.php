<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenants;

use App\Http\Controllers\Controller;
use App\Services\Setup\InstitutionSetupGuide;
use App\Services\Tenants\TenantManagementAccess;
use Illuminate\View\View;

/** Phase 9C: the institution's own setup guide with its progress (tenant.settings.view). */
final class SetupGuideController extends Controller
{
    public function __construct(private readonly TenantManagementAccess $access, private readonly InstitutionSetupGuide $guide) {}

    public function index(): View
    {
        $this->access->view('settings');
        $tenantId = $this->access->id();
        return view('setup.institution', ['guide' => $this->guide->for($tenantId), 'mode' => 'tenant', 'tenantId' => $tenantId,
            'tenant' => \Illuminate\Support\Facades\DB::table('tenant_institutions')->where('id', $tenantId)->first()]);
    }
}
