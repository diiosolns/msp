<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformTenantService;
use Illuminate\Http\Request;

class TenantStatusController extends Controller
{
    public function __construct(private readonly PlatformTenantService $service) {}
    public function index(Request $request)
    {
        $stats = $this->service->statistics();
        $tenants = $this->service->list($request->only('search','status'));
        return view('platform.tenant-status.index',compact('stats','tenants'));
    }
}
