<?php
namespace App\Services\Accounting;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Tenant- and branch-scoped read access to accounting registers. */
final class AccountingRegisterService
{
    public function __construct(private readonly BankingAccess $access) {}
    public function schema(string $key): array { return AccountingModuleSchema::get($key); }
    public function base(string $key)
    {
        $spec=$this->schema($key);
        $q=DB::table($spec['table'])->where('tenant_id',$this->access->tenantId());
        if(!empty($spec['branch'])) $q->whereIn('branch_id',$this->access->branchIds());
        if(!empty($spec['branch_nullable'])) $q->where(fn($b)=>$b->whereNull('branch_id')->orWhereIn('branch_id',$this->access->branchIds()));
        if($key==='balances') $q->whereIn('account_id',DB::table('acc_chart_of_accounts')->where('tenant_id',$this->access->tenantId())->select('id'));
        return $q;
    }
    public function list(Request $request,string $key): array
    {
        $this->access->view(BankingAccess::code($key,'view')); $spec=$this->schema($key);
        $dates=BankingDateFilter::resolve($request);
        $request->validate(['q'=>'nullable|string|max:150','status'=>'nullable|string|max:60','branch_id'=>'nullable|integer','account_id'=>'nullable|integer','per_page'=>'nullable|in:10,25,50,100']);
        $q=$this->base($key);
        if($request->filled('q') && $spec['search']){
            $term=trim($request->query('q'));
            $q->where(function($x) use($spec,$term){ foreach($spec['search'] as $col) $x->orWhere($col,'like','%'.$term.'%'); });
        }
        if($request->filled('status') && in_array('status',array_keys($spec['columns']),true)) $q->where('status',$request->query('status'));
        if($request->filled('branch_id') && (!empty($spec['branch']) || !empty($spec['branch_nullable']))) {
            $this->access->assertBranch((int)$request->query('branch_id'));
            $q->where('branch_id',(int)$request->query('branch_id'));
        }
        if($request->filled('account_id') && $key==='balances') $q->where('account_id',(int)$request->query('account_id'));
        if(!empty($spec['date_end'])) BankingDateFilter::overlap($q,$spec['date'],$spec['date_end'],$dates);
        elseif(!empty($spec['date'])) BankingDateFilter::apply($q,$spec['date'],$dates);
        else { // balances have no date: filter by overlapping fiscal period, not updated_at
            if($dates['from']) $q->whereIn('fiscal_period_id',DB::table('acc_fiscal_periods')->where('tenant_id',$this->access->tenantId())->whereDate('end_date','>=',$dates['from'])->select('id'));
            if($dates['to']) $q->whereIn('fiscal_period_id',DB::table('acc_fiscal_periods')->where('tenant_id',$this->access->tenantId())->whereDate('start_date','<=',$dates['to'])->select('id'));
        }
        $records=$q->orderByDesc('id')->paginate($this->access->pageSize())->withQueryString();
        return compact('records','dates','spec');
    }
    public function find(string $key,int $id): object
    { $this->access->view(BankingAccess::code($key,'view')); return $this->base($key)->where('id',$id)->first() ?? abort(404); }
    public function options(): array
    {
        $tenant=$this->access->tenantId();
        $gl=DB::table('acc_chart_of_accounts')->where('tenant_id',$tenant)->where('status','active')->orderBy('account_code')->get(['id','account_code','account_name']);
        return [
            'gl'=>$gl->map(fn($a)=>['id'=>$a->id,'label'=>$a->account_code.' — '.$a->account_name]),
            'branches'=>$this->access->branches()->map(fn($b)=>['id'=>$b->id,'label'=>$b->name]),
            'categories'=>DB::table('acc_expense_categories')->where('tenant_id',$tenant)->where('status','active')->orderBy('name')->get(['id','name'])->map(fn($a)=>['id'=>$a->id,'label'=>$a->name]),
            'vendors'=>DB::table('acc_vendors')->where('tenant_id',$tenant)->where('status','active')->orderBy('name')->get(['id','name'])->map(fn($a)=>['id'=>$a->id,'label'=>$a->name]),
            'type'=>collect(['asset','liability','equity','income','expense'])->map(fn($v)=>['id'=>$v,'label'=>ucfirst($v)]),
            'normal'=>collect(['debit','credit'])->map(fn($v)=>['id'=>$v,'label'=>ucfirst($v)]),
            'status'=>collect(['active','inactive'])->map(fn($v)=>['id'=>$v,'label'=>ucfirst($v)]),
            'currencies'=>collect(\App\Support\FormOptions::currencyOptions(null,$tenant))->map(fn($l,$c)=>['id'=>$c,'label'=>$l])->values(),
            'events'=>collect(\App\Support\FormOptions::glSourceEventGroups())->flatMap(fn($events,$group)=>collect($events)->map(fn($l,$e)=>['id'=>$e,'label'=>$l,'group'=>$group]))->values(),
            'product_types'=>collect(\App\Support\FormOptions::glProductTypes())->map(fn($l,$v)=>['id'=>$v,'label'=>$l])->values(),
            'products'=>DB::table('loan_products')->where('tenant_id',$tenant)->orderBy('code')->get(['id','code','name'])->map(fn($p)=>['id'=>$p->id,'label'=>$p->code.' — '.$p->name,'type'=>'loan'])
                ->merge(DB::table('savings_products')->where('tenant_id',$tenant)->orderBy('code')->get(['id','code','name'])->map(fn($p)=>['id'=>$p->id,'label'=>$p->code.' — '.$p->name,'type'=>'savings']))->values(),
            'debit_sources'=>collect(\App\Support\FormOptions::glAccountSources('debit'))->map(fn($l,$v)=>['id'=>$v,'label'=>$l])->values(),
            'credit_sources'=>collect(\App\Support\FormOptions::glAccountSources('credit'))->map(fn($l,$v)=>['id'=>$v,'label'=>$l])->values(),
        ];
    }
}
