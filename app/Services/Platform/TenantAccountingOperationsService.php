<?php
namespace App\Services\Platform;

use App\Support\Money\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TenantAccountingOperationsService
{
    private function fail(string $field, string $message): never { throw ValidationException::withMessages([$field=>$message]); }
    public function account(int $tenant, int $id, bool $posting = false): object
    {
        $q=DB::table('acc_chart_of_accounts')->where('tenant_id',$tenant)->where('id',$id);
        if ($posting) $q->where('status','active');
        $a=$q->first(); if (!$a) $this->fail('account','Account does not belong to this institution or is inactive.');
        if ($posting && DB::table('acc_chart_of_accounts')->where('tenant_id',$tenant)->where('parent_account_id',$id)->exists()) $this->fail('account','Parent accounts cannot receive journal postings.');
        return $a;
    }
    public function branch(int $tenant, int $branch): void
    {
        // Adapt this table if your BranchOffice model uses another table name.
        if (!DB::table((new \App\Models\Access\BranchOffice)->getTable())->where('tenant_id',$tenant)->where('id',$branch)->exists()) $this->fail('branch_id','Select a branch belonging to this institution.');
    }
    public function year(int $tenant, array $data): void
    {
        DB::transaction(function () use ($tenant,$data) {
            $overlap=DB::table('acc_fiscal_years')->where('tenant_id',$tenant)->where('start_date','<=',$data['end_date'])->where('end_date','>=',$data['start_date'])->exists();
            if ($overlap) $this->fail('start_date','Fiscal year overlaps an existing year.');
            $id=DB::table('acc_fiscal_years')->insertGetId(['tenant_id'=>$tenant,'name'=>$data['name'],'start_date'=>$data['start_date'],'end_date'=>$data['end_date'],'status'=>'open','created_at'=>now(),'updated_at'=>now()]);
            $start=\Carbon\CarbonImmutable::parse($data['start_date']); $end=\Carbon\CarbonImmutable::parse($data['end_date']); $n=1;
            while ($start->lte($end)) {
                $finish=$start->endOfMonth()->min($end);
                DB::table('acc_fiscal_periods')->insert(['tenant_id'=>$tenant,'fiscal_year_id'=>$id,'period_number'=>$n++,'start_date'=>$start->toDateString(),'end_date'=>$finish->toDateString(),'status'=>'open','created_at'=>now(),'updated_at'=>now()]);
                $start=$finish->addDay();
            }
        });
    }
    public function period(int $tenant,int $period,string $status): void
    {
        DB::transaction(function () use ($tenant,$period,$status) {
            $p=DB::table('acc_fiscal_periods')->where('tenant_id',$tenant)->where('id',$period)->lockForUpdate()->first(); abort_unless($p,404);
            if ($status==='open' && $p->status==='closed') $this->fail('status','Closed periods cannot be reopened through this screen.');
            if ($status==='closed' && DB::table('acc_journal_entries')->where('tenant_id',$tenant)->whereBetween('posting_date',[$p->start_date,$p->end_date])->whereNotIn('status',['posted','reversed'])->exists()) $this->fail('status','Resolve unposted journals before closing the period.');
            DB::table('acc_fiscal_periods')->where('id',$p->id)->where('tenant_id',$tenant)->update(['status'=>$status,'closed_by'=>$status==='closed'?auth()->id():null,'closed_at'=>$status==='closed'?now():null,'updated_at'=>now()]);
        });
    }
    public function mapping(int $tenant,array $data,?int $id=null): void
    {
        $this->account($tenant,(int)$data['debit_account_id'],true); $this->account($tenant,(int)$data['credit_account_id'],true);
        if ($data['debit_account_id']===$data['credit_account_id']) $this->fail('credit_account_id','Debit and credit accounts must differ.');
        $key=['tenant_id'=>$tenant,'source_event'=>$data['source_event'],'product_type'=>$data['product_type']??null,'product_id'=>$data['product_id']??null];
        DB::transaction(function () use ($tenant,$data,$id,$key) {
            $duplicate=DB::table('acc_gl_mappings')->where($key);
            if ($id) $duplicate->where('id','!=',$id);
            if ($duplicate->exists()) $this->fail('source_event','A mapping for this event and product already exists.');
            $payload=['debit_account_id'=>$data['debit_account_id'],'credit_account_id'=>$data['credit_account_id'],'active'=>(bool)($data['active']??false),'configuration'=>null,'updated_at'=>now()];
            if ($id) { if (!DB::table('acc_gl_mappings')->where('tenant_id',$tenant)->where('id',$id)->exists()) abort(404); DB::table('acc_gl_mappings')->where('tenant_id',$tenant)->where('id',$id)->update($payload+$key); }
            else DB::table('acc_gl_mappings')->insert($key+$payload+['created_at'=>now()]);
        });
    }
    public function deleteMapping(int $tenant,int $id): void { DB::table('acc_gl_mappings')->where('tenant_id',$tenant)->where('id',$id)->delete(); }
    public function createJournal(int $tenant,array $data,bool $opening=false): int
    {
        return DB::transaction(function () use ($tenant,$data,$opening) {
            DB::table('tenant_institutions')->where('id',$tenant)->lockForUpdate()->first() ?: abort(404);
            $this->branch($tenant,(int)$data['branch_id']);
            $date=$data['posting_date'];
            $period=DB::table('acc_fiscal_periods')->where('tenant_id',$tenant)->where('start_date','<=',$date)->where('end_date','>=',$date)->where('status','open')->first();
            if (!$period) $this->fail('posting_date','Posting date must fall within an open fiscal period.');
            if ($opening && DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('source_module','opening_balance')->exists()) $this->fail('opening','An opening balance journal already exists. Use adjustment journals for corrections.');
            $debit=Decimal::of('0'); $credit=Decimal::of('0'); $lines=[];
            foreach ($data['lines'] as $line) {
                $a=$this->account($tenant,(int)$line['account_id'],true);
                $rawD=(string)($line['debit']??'0'); $rawC=(string)($line['credit']??'0');
                $rawD=$rawD===''?'0':$rawD; $rawC=$rawC===''?'0':$rawC;
                if (!Decimal::isValid($rawD) || !Decimal::isValid($rawC)) $this->fail('lines','Amounts must be positive with at most four decimal places.');
                $d=Decimal::of($rawD); $c=Decimal::of($rawC);
                if (($d->isZero() && $c->isZero()) || ($d->isPositive() && $c->isPositive())) $this->fail('lines','Each line must contain one positive debit or credit.');
                if ($opening && $a->account_type==='income') $this->fail('lines','Opening balances should not post directly to income accounts.');
                $debit=$debit->plus($d); $credit=$credit->plus($c); $lines[]=['account_id'=>$a->id,'debit'=>Decimal::fmt($d),'credit'=>Decimal::fmt($c)];
            }
            if (!$debit->isEqualTo($credit) || !$debit->isPositive()) $this->fail('lines','Total debits and credits must be equal and greater than zero.');
            $currency=strtoupper($data['currency_code']);
            $tenantCurrency=DB::table('tenant_institutions')->where('id',$tenant)->value('currency_code');
            if ($currency!==strtoupper((string)$tenantCurrency)) $this->fail('currency_code','This workflow currently supports only the institution base currency.');
            $number=app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int)$tenant,'journal_entry',\Illuminate\Support\Carbon::parse($date));
            $id=DB::table('acc_journal_entries')->insertGetId(['tenant_id'=>$tenant,'branch_id'=>$data['branch_id'],'journal_number'=>$number,'posting_date'=>$date,'document_date'=>$data['document_date']??$date,'description'=>$data['description'],'source_module'=>$opening?'opening_balance':'platform_manual','source_type'=>null,'source_id'=>null,'currency_code'=>$currency,'exchange_rate'=>1,'total_debit'=>Decimal::fmt($debit),'total_credit'=>Decimal::fmt($credit),'status'=>'draft','created_at'=>now(),'updated_at'=>now()]);
            foreach ($lines as $line) DB::table('acc_journal_lines')->insert(['tenant_id'=>$tenant,'journal_entry_id'=>$id,'account_id'=>$line['account_id'],'description'=>$data['description'],'debit'=>$line['debit'],'credit'=>$line['credit'],'currency_code'=>$currency,'base_debit'=>$line['debit'],'base_credit'=>$line['credit'],'created_at'=>now(),'updated_at'=>now()]);
            return $id;
        });
    }
    public function post(int $tenant,int $id): void
    {
        DB::transaction(function () use ($tenant,$id) {
            $entry=DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('id',$id)->lockForUpdate()->first(); abort_unless($entry,404);
            if ($entry->status!=='draft') $this->fail('journal','Only draft journals may be posted.');
            if (!in_array($entry->source_module,['opening_balance','platform_manual'],true)) $this->fail('journal','Platform administration may post only platform-created journals.');
            if (!DB::table('acc_fiscal_periods')->where('tenant_id',$tenant)->where('start_date','<=',$entry->posting_date)->where('end_date','>=',$entry->posting_date)->where('status','open')->exists()) $this->fail('journal','Fiscal period is closed.');
            $lines=DB::table('acc_journal_lines')->where('tenant_id',$tenant)->where('journal_entry_id',$id)->get();
            if ($lines->count()<2) $this->fail('journal','Journal requires at least two lines.');
            $d=Decimal::of('0');$c=Decimal::of('0');
            foreach ($lines as $line) { $this->account($tenant,$line->account_id,true); $d=$d->plus(Decimal::of($line->debit)); $c=$c->plus(Decimal::of($line->credit)); }
            if (!$d->isEqualTo($c) || !$d->isPositive() || !Decimal::eq($d,$entry->total_debit) || !Decimal::eq($c,$entry->total_credit)) $this->fail('journal','Journal totals are not balanced.');
            DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('id',$id)->update(['status'=>'posted','posted_by'=>auth()->id(),'posted_at'=>now(),'updated_at'=>now()]);
        });
    }
    public function reverse(int $tenant,int $id,string $reason): void
    {
        DB::transaction(function () use ($tenant,$id,$reason) {
            $original=DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('id',$id)->lockForUpdate()->first(); abort_unless($original,404);
            if ($original->status!=='posted' || !in_array($original->source_module,['opening_balance','platform_manual'],true)) $this->fail('journal','Only posted platform-created journals may be reversed here.');
            if ($original->reversed_by_id) $this->fail('journal','Already reversed.');
            $today=now()->toDateString();
            $period=DB::table('acc_fiscal_periods')->where('tenant_id',$tenant)->where('start_date','<=',$today)->where('end_date','>=',$today)->where('status','open')->first();
            if (!$period) $this->fail('journal','Reversal requires an open fiscal period containing today.');
            $reverseId=DB::table('acc_journal_entries')->insertGetId(['tenant_id'=>$tenant,'branch_id'=>$original->branch_id,'journal_number'=>app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int)$tenant,'journal_entry',\Illuminate\Support\Carbon::parse($today)),'posting_date'=>$today,'document_date'=>$today,'description'=>'Reversal: '.$reason,'source_module'=>'platform_reversal','source_type'=>'acc_journal_entries','source_id'=>$id,'currency_code'=>$original->currency_code,'exchange_rate'=>$original->exchange_rate,'total_debit'=>$original->total_credit,'total_credit'=>$original->total_debit,'status'=>'posted','posted_by'=>auth()->id(),'posted_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
            foreach (DB::table('acc_journal_lines')->where('tenant_id',$tenant)->where('journal_entry_id',$id)->get() as $line) DB::table('acc_journal_lines')->insert(['tenant_id'=>$tenant,'journal_entry_id'=>$reverseId,'account_id'=>$line->account_id,'description'=>'Reversal: '.$reason,'debit'=>$line->credit,'credit'=>$line->debit,'currency_code'=>$line->currency_code,'base_debit'=>$line->base_credit,'base_credit'=>$line->base_debit,'client_id'=>$line->client_id,'loan_id'=>$line->loan_id,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('id',$id)->update(['status'=>'reversed','reversed_by_id'=>$reverseId,'reversal_reason'=>$reason,'updated_at'=>now()]);
        });
    }
}
