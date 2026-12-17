<?php
namespace App\Services\Accounting;

use App\Support\Money\Decimal;
use App\Models\Accounting\AccCashboxe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

final class CashboxService
{
    public function __construct(private readonly BankingAccess $access) {}
    public function query(Request $request)
    {
        $this->access->view('accounting.cashboxes.view');
        $q=$this->access->scope(AccCashboxe::query())->with(['branch:id,name','glAccount:id,account_code,account_name','custodianUser:id,name']);
        if($request->filled('q')){ $term=trim((string)$request->query('q'));
            $q->where(fn($x)=>$x->where('code','like',"%{$term}%")->orWhere('name','like',"%{$term}%")); }
        if($request->filled('status')) $q->where('status',$request->query('status'));
        if($request->filled('branch_id')) $q->where('branch_id',(int)$request->query('branch_id'));
        return BankingDateFilter::apply($q,'created_at',BankingDateFilter::resolve($request));
    }
    public function find(int $id): AccCashboxe
    { $this->access->view('accounting.cashboxes.view');return $this->access->scope(AccCashboxe::query())->with(['branch','glAccount','custodianUser'])->findOrFail($id); }
    public function options(): array
    {
        abort_unless($this->access->can('accounting.cashboxes.create') || $this->access->can('accounting.cashboxes.update'),403);$tenant=$this->access->tenantId();
        return [
            'branches'=>$this->access->branches(),
            'glAccounts'=>DB::table('acc_chart_of_accounts')->where('tenant_id',$tenant)->where('status','active')
                ->orderBy('account_code')->get(['id','account_code','account_name']),
            'custodians'=>DB::table('tenant_users as tu')->join('sys_users as u','u.id','=','tu.user_id')
                ->where('tu.tenant_id',$tenant)->where('tu.status','active')
                ->orderBy('u.name')->get(['u.id','u.name']),
        ];
    }
    private function validate(Request $request, ?AccCashboxe $existing=null): array
    {
        $tenant=$this->access->tenantId();
        \App\Services\Tenancy\ReferenceNumberGenerator::acceptSuggestion($request,'code');
        $data=$request->validate([
            'branch_id'=>['required','integer',Rule::exists('branch_offices','id')->where('tenant_id',$tenant)],
            'code'=>['nullable','string','max:60','regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('acc_cashboxes','code')->where('tenant_id',$tenant)->ignore($existing?->id)],
            'name'=>'required|string|max:255',
            'gl_account_id'=>['required','integer',Rule::exists('acc_chart_of_accounts','id')->where('tenant_id',$tenant)->where('status','active')],
            'custodian_user_id'=>['nullable','integer',Rule::exists('tenant_users','user_id')->where('tenant_id',$tenant)->where('status','active')],
            'opening_balance'=>'required|numeric|min:0|decimal:0,4',
            'status'=>['required',Rule::in(['active','inactive'])],
        ]);
        $this->access->assertBranch((int)$data['branch_id']);
        return $data;
    }
    private function requireInnoDB(): void
    {
        if(!\App\Support\Database\MySqlFamily::is()) return;
        $engine=DB::selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', ['acc_cashboxes']);
        abort_unless($engine && strtoupper($engine->engine)==='INNODB',503,'Convert acc_cashboxes to InnoDB before financial master-data writes.');
    }
    public function create(Request $request): AccCashboxe
    {
        $this->access->update('accounting.cashboxes.create');$data=$this->validate($request);$this->requireInnoDB();
        return DB::transaction(function() use($data){
            if(blank($data['code']??null)) $data['code']=app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next($this->access->tenantId(),'cashbox');
            $box=AccCashboxe::query()->create(array_merge($data,['tenant_id'=>$this->access->tenantId()]));
            $this->access->audit('accounting.cashbox.created','acc_cashboxes',$box->id,[], $box->getAttributes());
            return $box;
        });
    }
    public function update(Request $request,int $id): AccCashboxe
    {
        $this->access->update('accounting.cashboxes.update');$this->requireInnoDB();
        return DB::transaction(function() use($request,$id){
            $box=$this->access->scope(AccCashboxe::query())->lockForUpdate()->findOrFail($id);
            $data=$this->validate($request,$box);
            if(blank($data['code']??null)) $data['code']=$box->code; // blank keeps the current code
            $hasMovements=DB::table('acc_cash_movements')->where('tenant_id',$this->access->tenantId())->where('cashbox_id',$id)->exists();
            if($hasMovements){
                foreach(['branch_id','code','gl_account_id','opening_balance'] as $field){
                    if((string)$box->{$field} !== (string)$data[$field] &&
                        !($field==='opening_balance' && Decimal::eq($box->{$field},$data[$field]))){
                        throw ValidationException::withMessages([$field=>'Cannot change this field after cash movements exist.']);
                    }
                }
            }
            $before=$box->getAttributes();$box->fill($data)->save();
            $this->access->audit('accounting.cashbox.updated','acc_cashboxes',$box->id,$before,$box->getAttributes());
            return $box->refresh();
        });
    }
}
