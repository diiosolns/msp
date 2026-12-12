<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Setup\InstitutionSetupGuide;
use App\Services\Setup\PlatformSetupGuide;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Phase 9C: the platform setup guide (platform.settings.view) and the platform's view of one institution's setup
 * guide (platform.tenants.view), both with progress. Codes are enforced per route by EnsurePlatformAdmin.
 */
final class SetupGuideController extends Controller
{
    public function index(PlatformSetupGuide $platform, InstitutionSetupGuide $institutions): View
    {
        $tenants = DB::table('tenant_institutions')->orderBy('legal_name')->get(['id', 'code', 'legal_name', 'status']);
        $progress = $tenants->mapWithKeys(fn ($t) => [$t->id => $institutions->for((int) $t->id)]);
        return view('setup.platform', ['guide' => $platform->steps(), 'mode' => 'platform-self', 'tenants' => $tenants, 'progress' => $progress]);
    }

    public function tenant(string $tenant, InstitutionSetupGuide $institutions): View
    {
        abort_unless(ctype_digit($tenant), 404);
        $row = DB::table('tenant_institutions')->where('id', (int) $tenant)->first() ?? abort(404);
        return view('setup.institution', ['guide' => $institutions->for((int) $row->id), 'mode' => 'platform', 'tenantId' => (int) $row->id, 'tenant' => $row]);
    }
}
