<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\TenantAccountingService;
use App\Services\Platform\PlatformTenantService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TenantAccountingController extends Controller
{
    public function __construct(
        private TenantAccountingService $service,
        private PlatformTenantService $tenants
    ) {}

    private function tenant(int $tenant)
    {
        abort_unless($tenant > 0, 404);
        return $this->tenants->find($tenant);
    }
    public function index(int $tenant)
    {
        $institution=$this->tenant($tenant);
        $accounts=$this->service->accounts($tenant);
        $template=$this->service->template();
        return view('platform.tenants.accounting.index',compact('institution','accounts','template'));
    }
    public function initialize(Request $request,int $tenant)
    {
        $institution=$this->tenant($tenant);
        $data=$request->validate([
            'accounts'=>'required|array|min:1|max:250',
            'accounts.*.account_code'=>['required','string','max:60','regex:/^[A-Za-z0-9_-]+$/'],
            'accounts.*.account_name'=>'required|string|max:255',
            'accounts.*.account_type'=>['required',Rule::in(['asset','liability','equity','income','expense'])],
            'accounts.*.normal_balance'=>['required',Rule::in(['debit','credit'])],
            'accounts.*.parent_code'=>'nullable|string|max:60',
            'accounts.*.is_control_account'=>'nullable|boolean',
            'accounts.*.allow_manual_posting'=>'nullable|boolean',
        ]);
        $rows=$data['accounts'];
        if (count(array_unique(array_column($rows,'account_code'))) !== count($rows)) {
            return back()->withInput()->withErrors(['accounts'=>'Duplicate account codes in selection.']);
        }
        foreach ($rows as $row) {
            if (!empty($row['parent_code'])) {
                $parent=collect($rows)->firstWhere('account_code',$row['parent_code']);
                if ($parent && $parent['account_type'] !== $row['account_type']) return back()->withInput()->withErrors(['accounts'=>'Parent and child account types must match.']);
            }
        }
        $count=$this->service->initialize($tenant,$rows,$institution->currency_code ?: 'TZS');
        return redirect()->route('platform.tenants.accounting.index',$tenant)->with('success',"{$count} accounts created. Existing accounts were preserved.");
    }
    private function validated(Request $request,int $tenant,?int $id=null): array
    {
        return $request->validate([
            'account_code'=>['required','string','max:60','regex:/^[A-Za-z0-9_-]+$/',Rule::unique('acc_chart_of_accounts','account_code')->where('tenant_id',$tenant)->ignore($id)],
            'account_name'=>'required|string|max:255',
            'account_type'=>['required',Rule::in(['asset','liability','equity','income','expense'])],
            'normal_balance'=>['required',Rule::in(['debit','credit'])],
            'parent_code'=>'nullable|string|max:60',
            'currency_code'=>['nullable','string','size:3',\App\Support\FormOptions::currencyRule($id ? \Illuminate\Support\Facades\DB::table('acc_chart_of_accounts')->where('tenant_id',$tenant)->where('id',$id)->value('currency_code') : null, $tenant)],
            'is_control_account'=>'nullable|boolean',
            'allow_manual_posting'=>'nullable|boolean',
            'status'=>['required',Rule::in(['active','inactive'])],
        ]);
    }
    public function store(Request $request,int $tenant)
    {
        $institution=$this->tenant($tenant);
        $data=$this->validated($request,$tenant);
        $data['currency_code'] ??= $institution->currency_code;
        $id=$this->service->initialize($tenant,[$data],$data['currency_code'] ?: 'TZS');
        return back()->with('success',"{$id} account created.");
    }
    public function update(Request $request,int $tenant,int $account)
    {
        $this->tenant($tenant);
        $data=$this->validated($request,$tenant,$account);
        $this->service->update($tenant,$account,$data);
        return back()->with('success','Account updated.');
    }
    public function destroy(int $tenant,int $account)
    {
        $this->tenant($tenant);
        $this->service->delete($tenant,$account);
        return back()->with('success','Unused account deleted.');
    }
}
