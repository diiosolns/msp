<?php
namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformTenantService;
use App\Services\Platform\TenantAccountingOperationsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TenantAccountingOperationsController extends Controller
{
    public function __construct(private PlatformTenantService $tenants,private TenantAccountingOperationsService $service) {}
    private function institution(int $tenant): object { abort_unless($tenant>0,404); return $this->tenants->find($tenant); }
    public function index(int $tenant)
    {
        $institution=$this->institution($tenant);
        $accounts=DB::table('acc_chart_of_accounts')->where('tenant_id',$tenant)->orderBy('account_code')->get();
        $mappings=DB::table('acc_gl_mappings')->where('tenant_id',$tenant)->orderBy('source_event')->get();
        $years=DB::table('acc_fiscal_years')->where('tenant_id',$tenant)->orderByDesc('start_date')->get();
        $periods=DB::table('acc_fiscal_periods')->where('tenant_id',$tenant)->orderByDesc('start_date')->get();
        $journals=DB::table('acc_journal_entries')->where('tenant_id',$tenant)->orderByDesc('id')->limit(100)->get();
        $branches=DB::table((new \App\Models\Access\BranchOffice)->getTable())->where('tenant_id',$tenant)->orderBy('id')->get();
        $loanProducts=DB::table('loan_products')->where('tenant_id',$tenant)->orderBy('code')->get(['id','code','name']);
        $savingsProducts=DB::table('savings_products')->where('tenant_id',$tenant)->orderBy('code')->get(['id','code','name']);
        $currencies=\App\Support\FormOptions::currencies();
        return view('platform.tenants.accounting.operations',compact('institution','accounts','mappings','years','periods','journals','branches','loanProducts','savingsProducts','currencies'));
    }
    public function mapping(Request $request,int $tenant)
    {
        $this->institution($tenant);
        $data=$request->validate($this->mappingRules($request,$tenant));
        $this->service->mapping($tenant,$data);
        return back()->with('success','GL mapping saved.');
    }
    public function updateMapping(Request $request,int $tenant,int $mapping)
    {
        $this->institution($tenant);
        $data=$request->validate($this->mappingRules($request,$tenant,DB::table('acc_gl_mappings')->where('tenant_id',$tenant)->where('id',$mapping)->first()));
        $this->service->mapping($tenant,$data,$mapping);
        return back()->with('success','GL mapping updated.');
    }
    /** Source event and product type come from FormOptions; a specific product must belong to this institution. */
    private function mappingRules(Request $request,int $tenant,?object $existing=null): array
    {
        return ['source_event'=>['required','string','max:255',\App\Support\FormOptions::rule(\App\Support\FormOptions::glSourceEvents(),$existing->source_event??null)],
            'product_type'=>['nullable','string','max:255',\App\Support\FormOptions::rule(\App\Support\FormOptions::glProductTypes(),$existing->product_type??null)],
            'product_id'=>['nullable','integer','min:1','prohibited_if:product_type,null',function($attribute,$value,$fail) use($request,$tenant){
                $table=['loan'=>'loan_products','savings'=>'savings_products'][$request->input('product_type')]??null;
                if(!$table || !DB::table($table)->where('tenant_id',$tenant)->where('id',(int)$value)->exists()) $fail('Choose a product of the selected product type.');
            }],
            'debit_account_id'=>'required|integer','credit_account_id'=>'required|integer','active'=>'nullable|boolean'];
    }
    public function deleteMapping(int $tenant,int $mapping)
    {
        $this->institution($tenant); $this->service->deleteMapping($tenant,$mapping); return back()->with('success','GL mapping removed.');
    }
    public function year(Request $request,int $tenant)
    {
        $this->institution($tenant);
        $data=$request->validate(['name'=>'required|string|max:255','start_date'=>'required|date','end_date'=>'required|date|after:start_date']);
        $this->service->year($tenant,$data); return back()->with('success','Fiscal year and monthly periods created.');
    }
    public function period(Request $request,int $tenant,int $period)
    {
        $this->institution($tenant); $data=$request->validate(['status'=>['required',Rule::in(['open','closed'])]]);
        $this->service->period($tenant,$period,$data['status']); return back()->with('success','Period updated.');
    }
    public function journal(Request $request,int $tenant)
    {
        $institution=$this->institution($tenant);
        $data=$request->validate(['branch_id'=>'required|integer','posting_date'=>'required|date','document_date'=>'nullable|date','description'=>'required|string|max:1000','currency_code'=>'required|string|size:3','opening'=>'nullable|boolean','lines'=>'required|array|min:2|max:50','lines.*.account_id'=>'required|integer','lines.*.debit'=>'nullable|numeric|min:0|max:999999999999','lines.*.credit'=>'nullable|numeric|min:0|max:999999999999']);
        $opening=(bool)($data['opening']??false);
        $id=$this->service->createJournal($tenant,$data,$opening);
        return back()->with('success',($opening?'Opening balance':'Manual').' journal #'.$id.' created as draft. Review and post separately.');
    }
    public function post(int $tenant,int $journal)
    {
        $this->institution($tenant); $this->service->post($tenant,$journal); return back()->with('success','Journal posted.');
    }
    public function reverse(Request $request,int $tenant,int $journal)
    {
        $this->institution($tenant); $data=$request->validate(['reason'=>'required|string|min:5|max:1000']);
        $this->service->reverse($tenant,$journal,$data['reason']); return back()->with('success','Reversal journal posted.');
    }
}
