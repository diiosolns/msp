<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformTenantService;
use App\Services\Platform\PlatformOnboardingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TenantController extends Controller
{
    public function __construct(private readonly PlatformTenantService $service, private readonly PlatformOnboardingService $onboarding) {}
    private function id($id): int { abort_unless(ctype_digit((string)$id) && (int)$id > 0,404); return (int)$id; }

    public function index(Request $request)
    {
        $tenants = $this->service->list($request->only('search','status'));
        $stats = $this->service->statistics();
        return view('platform.tenants.index',compact('tenants','stats'));
    }
    public function create() { return view('platform.tenants.form',['tenant'=>null]); }
    public function store(Request $request)
    {
        $id = $this->service->create($this->validated($request));
        return redirect()->route('platform.tenants.show',$id)->with('success','Institution registered.');
    }
    public function show($tenant)
    {
        $tenant = $this->service->find($this->id($tenant));
        $counts = $this->service->counts($tenant->id);
        $readiness = $this->onboarding->readiness($tenant);
        $domains = DB::table('tenant_domains')->where('tenant_id',$tenant->id)->orderByDesc('is_primary')->get();
        $setup=app(\App\Services\Setup\InstitutionSetupGuide::class)->for((int) $tenant->id);
        return view('platform.tenants.show',compact('tenant','counts','readiness','domains','setup'));
    }
    public function edit($tenant)
    {
        $tenant = $this->service->find($this->id($tenant));
        return view('platform.tenants.form',compact('tenant'));
    }
    public function update(Request $request,$tenant)
    {
        $id = $this->id($tenant);
        $this->service->update($id,$this->validated($request));
        return redirect()->route('platform.tenants.show',$id)->with('success','Institution updated.');
    }
    public function destroy($tenant)
    {
        $this->service->deleteIfEmpty($this->id($tenant));
        return redirect()->route('platform.tenants.index')->with('success','Empty institution deleted.');
    }
    public function status(Request $request,$tenant)
    {
        $data = $request->validate(['status'=>['required',Rule::in(PlatformTenantService::STATUSES)],'reason'=>'nullable|string|max:1000']);
        $this->service->changeStatus($this->id($tenant),$data['status'],$data['reason'] ?? null);
        return back()->with('success','Institution status updated.');
    }
    private function validated(Request $request): array
    {
        return $request->validate([
            'code'=>'required|string|max:60|regex:/^[A-Za-z0-9_-]+$/',
            'slug'=>'required|string|max:100|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            'legal_name'=>'required|string|max:255', 'trading_name'=>'nullable|string|max:255',
            'registration_number'=>'nullable|string|max:255', 'tax_number'=>'nullable|string|max:255',
            'license_number'=>'nullable|string|max:255','license_expiry'=>'nullable|date',
            'institution_type'=>'required|string|max:100','email'=>'required|email|max:255',
            'phone'=>'nullable|string|max:60','address'=>'nullable|string|max:3000',
            'country_code'=>'required|string|size:2|alpha', 'currency_code'=>'required|string|size:3|alpha',
            'timezone'=>['required','timezone'],
        ]);
    }
}
