<?php
namespace App\Services\Accounting;

use App\Support\Money\Decimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Creates balanced draft journals; never silently posts GL balances. */
final class JournalService
{
    public function __construct(private readonly BankingAccess $access,private readonly AccountingRegisterService $register,private readonly JournalWorkflowAccess $workflowAccess) {}
    private function requireInnoDB(): void
    {
        if(!\App\Support\Database\MySqlFamily::is()) return;
        foreach(['acc_journal_entries','acc_journal_lines'] as $table){
            $row=DB::selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]);
            abort_unless($row && strtoupper($row->engine)==='INNODB',503,'Convert '.$table.' to InnoDB before journal writes.');
        }
    }
    public function validateLines(array $lines,int $tenant,?string $currency=null): array
    {
        $debit='0.0000';$credit='0.0000';$validated=[];
        foreach($lines as $i=>$line){
            // bcadd() would silently truncate a fifth decimal and throws on malformed input: validate first.
            foreach(['debit','credit'] as $side){ $raw=trim((string)($line[$side]??'0')); if(!Decimal::isValid($raw===''?'0':$raw)) throw ValidationException::withMessages(['lines.'.$i.'.'.$side=>'Enter an amount with at most four decimal places.']); }
            $d=bcadd(trim((string)($line['debit']??'0'))?:'0','0',4);$c=bcadd(trim((string)($line['credit']??'0'))?:'0','0',4);
            if(bccomp($d,'0',4)<0||bccomp($c,'0',4)<0||(bccomp($d,'0',4)>0&&bccomp($c,'0',4)>0)||(bccomp($d,'0',4)===0&&bccomp($c,'0',4)===0)) throw ValidationException::withMessages(['lines.'.$i.'.debit'=>'Each line must contain either a positive debit or a positive credit.']);
            $account=DB::table('acc_chart_of_accounts')->where('tenant_id',$tenant)->where('id',$line['account_id'])->where('status','active')->first();
            if(!$account) throw ValidationException::withMessages(['lines.'.$i.'.account_id'=>'Select an active GL account.']);
            if(!$account->allow_manual_posting || $account->is_control_account) throw ValidationException::withMessages(['lines.'.$i.'.account_id'=>'Manual posting is disabled for this GL account or it is a control account.']);
            if($currency && $account->currency_code && strtoupper($account->currency_code)!==strtoupper($currency)) throw ValidationException::withMessages(['lines.'.$i.'.account_id'=>'Account currency must match journal currency.']);
            $debit=bcadd($debit,$d,4);$credit=bcadd($credit,$c,4);$validated[]=['account_id'=>(int)$line['account_id'],'description'=>$line['description']??null,'debit'=>$d,'credit'=>$c];
        }
        if(bccomp($debit,'0',4)<=0 || bccomp($debit,$credit,4)!==0) throw ValidationException::withMessages(['lines'=>'Total debits must equal total credits and be greater than zero.']);
        return [$validated,$debit];
    }
    public function assertOpenPeriod(int $tenant,string $date): void
    {
        abort_unless(DB::table('acc_fiscal_periods')->where('tenant_id',$tenant)->where('status','open')->whereDate('start_date','<=',$date)->whereDate('end_date','>=',$date)->exists(),422,'The posting date must belong to an open fiscal period.');
    }
    public function validatedInput(Request $request): array
    {
        abort_unless(extension_loaded('bcmath'),503,'PHP BCMath extension is required for exact financial arithmetic.');
        \App\Services\Tenancy\ReferenceNumberGenerator::acceptSuggestion($request,'journal_number');
        return $request->validate([
            'branch_id'=>'required|integer','journal_number'=>'nullable|string|max:255','posting_date'=>'required|date_format:Y-m-d',
            'document_date'=>'required|date_format:Y-m-d','description'=>'required|string|max:5000',
            'currency_code'=>['required','string','size:3',\App\Support\FormOptions::currencyRule(null,$this->access->tenantId())],'exchange_rate'=>'required|numeric|gt:0|decimal:0,8',
            'lines'=>'required|array|min:2|max:100','lines.*.account_id'=>'required|integer',
            'lines.*.description'=>'nullable|string|max:255','lines.*.debit'=>'required|numeric|min:0|decimal:0,4',
            'lines.*.credit'=>'required|numeric|min:0|decimal:0,4',
            'assigned_to'=>'nullable|integer|min:1',
        ]);
    }
    public function create(Request $request): int
    {
        $this->workflowAccess->assertWriter();$tenant=$this->access->tenantId();
        $data=$this->validatedInput($request);
        $this->access->assertBranch((int)$data['branch_id']);
        $this->assertOpenPeriod($tenant,$data['posting_date']);
        abort_if(filled($data['journal_number']??null) && DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('journal_number',$data['journal_number'])->exists(),422,'Journal number already exists.');
        [$lines,$total]=$this->validateLines($data['lines'],$tenant,strtoupper($data['currency_code']));
        if (!empty($data['assigned_to'])) $this->workflowAccess->assertEligible((int)$data['assigned_to'],(int)$data['branch_id']);
        $this->requireInnoDB();
        return DB::transaction(function() use($data,$tenant,$lines,$total){
            // Left blank, the number comes from the institution's journal entry Number sequence.
            if(blank($data['journal_number']??null)) $data['journal_number']=app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next($tenant,'journal_entry',\Illuminate\Support\Carbon::parse($data['posting_date']));
            $id=DB::table('acc_journal_entries')->insertGetId([
                'tenant_id'=>$tenant,'branch_id'=>$data['branch_id'],'journal_number'=>$data['journal_number'],
                'posting_date'=>$data['posting_date'],'document_date'=>$data['document_date'],'description'=>$data['description'],
                'source_module'=>'manual','source_type'=>null,'source_id'=>null,'currency_code'=>strtoupper($data['currency_code']),
                'exchange_rate'=>$data['exchange_rate'],'total_debit'=>$total,'total_credit'=>$total,'status'=>'draft',
                'created_by'=>(int)auth()->id(),'assigned_to'=>$data['assigned_to']??null,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            $this->insertLines($id,$tenant,$lines,strtoupper($data['currency_code']),(string)$data['exchange_rate']);
            $this->workflowAccess->event($id,'draft_created',null,isset($data['assigned_to'])?(int)$data['assigned_to']:null);
            $this->access->audit('accounting.journal.draft_created','acc_journal_entries',$id,[],['journal_number'=>$data['journal_number'],'total_debit'=>$total,'status'=>'draft']);
            return $id;
        });
    }
    public function insertLines(int $id,int $tenant,array $lines,string $currency,string $rate): void
    {
        foreach($lines as $line){
            $line['tenant_id']=$tenant;$line['journal_entry_id']=$id;$line['currency_code']=$currency;
            $line['base_debit']=bcmul($line['debit'],$rate,4);
            $line['base_credit']=bcmul($line['credit'],$rate,4);
            $line['created_at']=now();$line['updated_at']=now();
            DB::table('acc_journal_lines')->insert($line);
        }
    }
    public function prepareReversal(int $id,Request $request): int
    {
        abort_unless(extension_loaded('bcmath'),503,'PHP BCMath extension is required for exact financial arithmetic.');
        $this->workflowAccess->assertWriter();$tenant=$this->access->tenantId();
        $data=$request->validate(['reason'=>'required|string|min:10|max:2000','posting_date'=>'required|date_format:Y-m-d']);
        $this->assertOpenPeriod($tenant,$data['posting_date']);$this->requireInnoDB();
        return DB::transaction(function() use($id,$tenant,$data){
            $original=$this->register->base('journals')->where('id',$id)->lockForUpdate()->first();
            abort_unless($original,404);
            abort_unless($original->status==='posted' && !$original->reversed_by_id,422,'Only posted, unreversed journals can be reversed.');
            abort_if(DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('source_module','accounting')->where('source_type','reversal_draft')->where('source_id',$id)->exists(),422,'A reversal draft already exists.');
            $lines=DB::table('acc_journal_lines')->where('tenant_id',$tenant)->where('journal_entry_id',$id)->get();
            abort_if($lines->count()<2,422,'Journal lines are missing.');
            $number=app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next($tenant,'journal_entry',\Illuminate\Support\Carbon::parse($data['posting_date']));
            $new=DB::table('acc_journal_entries')->insertGetId([
                'tenant_id'=>$tenant,'branch_id'=>$original->branch_id,'journal_number'=>$number,'posting_date'=>$data['posting_date'],
                'document_date'=>$data['posting_date'],'description'=>'Reversal draft for '.$original->journal_number.': '.$data['reason'],
                'source_module'=>'accounting','source_type'=>'reversal_draft','source_id'=>$id,
                'currency_code'=>$original->currency_code,'exchange_rate'=>$original->exchange_rate,
                'total_debit'=>$original->total_credit,'total_credit'=>$original->total_debit,'status'=>'draft',
                'reversal_reason'=>$data['reason'],'created_by'=>(int)auth()->id(),'created_at'=>now(),'updated_at'=>now(),
            ]);
            foreach($lines as $line){ DB::table('acc_journal_lines')->insert([
                'tenant_id'=>$tenant,'journal_entry_id'=>$new,'account_id'=>$line->account_id,'description'=>$line->description,
                'debit'=>$line->credit,'credit'=>$line->debit,'currency_code'=>$line->currency_code,
                'base_debit'=>$line->base_credit,'base_credit'=>$line->base_debit,
                'client_id'=>$line->client_id,'loan_id'=>$line->loan_id,'created_at'=>now(),'updated_at'=>now(),
            ]); }
            $this->workflowAccess->event($new,'reversal_draft_created',null,null,'Original journal '.$id);
            $this->access->audit('accounting.journal.reversal_draft_created','acc_journal_entries',$new,[],['original_id'=>$id,'status'=>'draft']);
            return $new;
        });
    }
}
