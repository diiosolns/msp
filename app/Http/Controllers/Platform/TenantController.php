<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformTenantService;
use App\Services\Platform\PlatformOnboardingService;
use App\Services\Tenancy\InstitutionOwnerProvisioner;
use App\Support\InstitutionOptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TenantController extends Controller
{
    public function __construct(private readonly PlatformTenantService $service, private readonly PlatformOnboardingService $onboarding, private readonly InstitutionOwnerProvisioner $owners) {}
    private function id($id): int { abort_unless(ctype_digit((string)$id) && (int)$id > 0,404); return (int)$id; }

    public function index(Request $request)
    {
        $tenants = $this->service->list($request->only('search','status'));
        $stats = $this->service->statistics();
        return view('platform.tenants.index',compact('tenants','stats'));
    }
    public function create() { return view('platform.tenants.form',['tenant'=>null,'owner'=>null]); }
    public function store(Request $request)
    {
        $data = $this->validated($request, null, [
            'owner_name'=>'required|string|min:3|max:191',
            'owner_email'=>'required|email:rfc|max:191',
            'owner_phone'=>'nullable|string|max:30',
        ]);
        // Phase 9E: the owner account is created with the institution, in the same transaction.
        $result = $this->service->create($data);
        $message = 'Institution registered with its owner account ('.$result['owner_email'].').';
        if ($result['owner_created']) {
            $message .= $this->owners->sendSetPasswordLink($result['owner_email'])
                ? ' A link to set the password was emailed to the owner.'
                : ' The set-password email could not be sent; the owner can use "Forgot password" on the sign-in page.';
        } else {
            $message .= ' The existing account was made owner.';
        }
        return redirect()->route('platform.tenants.show',$result['id'])->with('success',$message);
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
        $owner = $this->owners->ownerOf((int) $tenant->id);
        return view('platform.tenants.form',compact('tenant','owner'));
    }
    public function update(Request $request,$tenant)
    {
        $id = $this->id($tenant);
        $current = $this->service->find($id);
        $this->service->update($id,$this->validated($request,$current));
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
    /**
     * Phase 9E: type, country, currency and timezone come from fixed lists. On edit the institution's current value
     * stays valid even when it predates the lists, so saving an older record does not force a change.
     */
    private function validated(Request $request, ?object $current = null, array $extra = []): array
    {
        $allowed = fn (array $options, string $field) => Rule::in(array_keys(InstitutionOptions::withCurrent($options, $current?->$field)));
        return $request->validate([
            'code'=>'required|string|max:60|regex:/^[A-Za-z0-9_-]+$/',
            'slug'=>'required|string|max:100|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            'legal_name'=>'required|string|max:255', 'trading_name'=>'nullable|string|max:255',
            'registration_number'=>'nullable|string|max:255', 'tax_number'=>'nullable|string|max:255',
            'license_number'=>'nullable|string|max:255','license_expiry'=>'nullable|date',
            'institution_type'=>['required','string',$allowed(InstitutionOptions::types(),'institution_type')],'email'=>'required|email|max:255',
            'phone'=>'nullable|string|max:60','address'=>'nullable|string|max:3000',
            'country_code'=>['required','string',$allowed(InstitutionOptions::countries(),'country_code')],
            'currency_code'=>['required','string',$allowed(InstitutionOptions::currencies(),'currency_code')],
            'timezone'=>['required','timezone',$allowed(InstitutionOptions::timezones(),'timezone')],
        ] + $extra);
    }
}
