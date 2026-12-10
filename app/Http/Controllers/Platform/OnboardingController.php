<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformOnboardingService;
use App\Services\Platform\PlatformTenantService;
use Illuminate\Http\Request;

class OnboardingController extends Controller
{
    public function __construct(private readonly PlatformTenantService $tenants, private readonly PlatformOnboardingService $onboarding) {}
    public function index(Request $request)
    {
        $tenants = $this->tenants->list(['status'=>$request->input('status','pending'),'search'=>$request->input('search')]);
        $readiness = [];
        foreach ($tenants as $tenant) $readiness[$tenant->id] = $this->onboarding->readiness($tenant);
        return view('platform.onboarding.index',compact('tenants','readiness'));
    }
}
