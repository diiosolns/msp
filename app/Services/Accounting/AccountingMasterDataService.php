<?php
namespace App\Services\Accounting;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Validated master-data writes. Journal posting is intentionally excluded. */
final class AccountingMasterDataService
{
    public function __construct(private readonly BankingAccess $access,private readonly AccountingRegisterService $register) {}
    public function validateData(Request $request,string $key,?object $existing=null): array
    {
        $spec=AccountingModuleSchema::get($key);
        abort_unless(!empty($spec['write']) && !in_array($key,['journals'],true),405);
        $rules=[];
        foreach($spec['fields'] as $field=>$details) $rules[$field]=explode('|',$details[2]);
        $tenant=$this->access->tenantId();
        if(!empty($spec['unique'])) $rules[$spec['unique']][]=Rule::unique($spec['table'],$spec['unique'])->where('tenant_id',$tenant)->ignore($existing?->id);
        $data=$request->validate($rules);
        foreach($spec['fields'] as $field=>$details){
            if($details[1]==='checkbox') $data[$field]=$request->boolean($field);
            if(($details[1]==='select') && ($details[5]??null)==='gl' && isset($data[$field])) {
                abort_unless(DB::table('acc_chart_of_accounts')->where('tenant_id',$tenant)->where('id',$data[$field])->where('status','active')->exists(),422,'Invalid GL account.');
            }
        }
        if(isset($data['branch_id'])) $this->access->assertBranch((int)$data['branch_id']);
        foreach(['category_id'=>'acc_expense_categories','vendor_id'=>'acc_vendors'] as $field=>$table){
            if(isset($data[$field])) abort_unless(DB::table($table)->where('tenant_id',$tenant)->where('id',$data[$field])->where('status','active')->exists(),422,'Invalid '.$field);
        }
        if(isset($data['parent_account_id'])) {
            abort_unless(DB::table('acc_chart_of_accounts')->where('tenant_id',$tenant)->where('id',$data['parent_account_id'])->exists(),422,'Invalid parent account.');
            if($existing && (int)$data['parent_account_id']===(int)$existing->id) throw ValidationException::withMessages(['parent_account_id'=>'An account cannot be its own parent.']);
            if($existing){ $parent=(int)$data['parent_account_id'];$seen=[];while($parent && !isset($seen[$parent])){ $seen[$parent]=true; if($parent===(int)$existing->id) throw ValidationException::withMessages(['parent_account_id'=>'Circular parent hierarchy is not allowed.']); $parent=(int)(DB::table('acc_chart_of_accounts')->where('tenant_id',$tenant)->where('id',$parent)->value('parent_account_id')??0); } }
        }
        if(isset($data['currency_code'])) $data['currency_code']=strtoupper($data['currency_code']);
        if($key==='mappings' && isset($data['configuration'])) $data['configuration']=json_encode(json_decode($data['configuration'],true),JSON_THROW_ON_ERROR);
        return $data;
    }
    private function requireTransactional(string $table): void
    {
        if(!\App\Support\Database\MySqlFamily::is()) return;
        $row=DB::selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]);
        abort_unless($row && strtoupper($row->engine)==='INNODB',503,'Convert '.$table.' to InnoDB before writes.');
    }
    public function save(Request $request,string $key,?int $id=null): object
    {
        $this->access->update(BankingAccess::code($key,$id?'update':'create'));$spec=AccountingModuleSchema::get($key);
        abort_unless(!empty($spec['write']) && $key!=='journals',405);
        $this->requireTransactional($spec['table']);
        return DB::transaction(function() use($request,$key,$id,$spec){
            $existing=$id?$this->register->base($key)->lockForUpdate()->where('id',$id)->first():null;
            if($id && !$existing) abort(404);
            $data=$this->validateData($request,$key,$existing);
            if($key==='chart-of-accounts' && $existing){
                $hasJournal=DB::table('acc_journal_lines')->where('tenant_id',$this->access->tenantId())->where('account_id',$id)->exists();
                if($hasJournal) foreach(['account_type','normal_balance','currency_code'] as $col){ if((string)($existing->{$col}??'')!==(string)($data[$col]??'')) throw ValidationException::withMessages([$col=>'Cannot modify this property after journal entries exist.']); }
            }
            if($key==='expenses' && $existing && $existing->status!=='draft') abort(422,'Only draft expenses can be edited.');
            if($key==='expenses' && $existing && !empty($existing->journal_entry_id)) abort(422,'Posted expenses cannot be edited.');
            if($key==='mappings' && $existing && $existing->active && !empty($data['active'])) { /* active mapping remains editable by authorized staff */ }
            if($existing){
                DB::table($spec['table'])->where('tenant_id',$this->access->tenantId())->where('id',$id)->update($data+['updated_at'=>now()]);$newId=$id;
            } else {
                if($key==='expenses') $data+=['status'=>'draft','requested_by'=>(int)auth()->id(),'tax_amount'=>0];
                $newId=DB::table($spec['table'])->insertGetId($data+['tenant_id'=>$this->access->tenantId(),'created_at'=>now(),'updated_at'=>now()]);
            }
            $result=$this->register->base($key)->where('id',$newId)->first();
            $this->access->audit('accounting.'.$key.($id?'.updated':'.created'),$spec['table'],$newId,$existing?(array)$existing:[],(array)$result);
            return $result;
        });
    }
}
