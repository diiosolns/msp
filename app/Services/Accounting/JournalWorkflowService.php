<?php
namespace App\Services\Accounting;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Journal lifecycle and atomic branch-period GL posting. No floats in accounting calculations. */
final class JournalWorkflowService
{
    public function __construct(
        private readonly BankingAccess $access,
        private readonly JournalWorkflowAccess $auth,
        private readonly JournalService $drafts
    ) {}

    private function ready(): int
    {
        abort_unless(extension_loaded('bcmath'),503,'PHP BCMath extension is required for exact financial arithmetic.');
        $this->auth->assertWriter();
        if (\App\Support\Database\MySqlFamily::is()) {
            foreach (['acc_journal_entries','acc_journal_lines','acc_account_balances','acc_fiscal_periods','acc_chart_of_accounts','acc_journal_events'] as $table) {
                $engine=DB::selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]);
                abort_unless($engine && strtoupper($engine->engine)==='INNODB',503,$table.' must use InnoDB for safe journal posting.');
            }
        }
        return $this->access->tenantId();
    }

    private function lock(int $tenant,int $id): object
    {
        $j=DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('id',$id)->lockForUpdate()->first();
        abort_unless($j,404);
        $this->access->assertBranch((int)$j->branch_id);
        return $j;
    }

    private function requireStatus(object $j,string ...$allowed): void
    {
        abort_unless(in_array($j->status,$allowed,true),422,'This journal is not in the required workflow state.');
    }

    /** An owner may exercise an exceptional single-user workflow, with explicit justification. */
    private function ownerReason(Request $r): string
    {
        $data=$r->validate(['owner_reason'=>'required|string|min:10|max:1000']);
        return trim($data['owner_reason']);
    }

    public function settings(): object
    {
        return DB::table('acc_journal_settings')->where('tenant_id',$this->access->tenantId())->first()
            ?? (object)['approval_mode'=>'standard','separate_poster'=>false];
    }

    public function updateSettings(Request $r): void
    {
        $this->ready();
        abort_unless($this->auth->manager((int)auth()->id()),403,'Only an institution owner or tenant administrator may configure journal workflow.');
        $data=$r->validate(['approval_mode'=>'required|in:standard,advanced','separate_poster'=>'required|boolean']);
        abort_if($data['approval_mode']==='standard' && (bool)$data['separate_poster'],422,'Separate poster is available in advanced mode only.');
        DB::transaction(function() use($data) {
            DB::table('acc_journal_settings')->updateOrInsert(['tenant_id'=>$this->access->tenantId()],[
                'approval_mode'=>$data['approval_mode'],'separate_poster'=>(bool)$data['separate_poster'],
                'updated_by'=>(int)auth()->id(),'updated_at'=>now(),
            ]);
            $this->access->audit('accounting.journal.settings_updated','acc_journal_settings',$this->access->tenantId(),null,$data);
        },3);
    }

    public function updateDraft(int $id,Request $r): void
    {
        $tenant=$this->ready();
        $data=$this->drafts->validatedInput($r);
        DB::transaction(function() use($tenant,$id,$data) {
            $j=$this->lock($tenant,$id); $this->requireStatus($j,'draft','rejected');
            abort_unless((int)$j->created_by===(int)auth()->id() || $this->auth->manager((int)auth()->id()),403);
            abort_unless($j->source_module==='manual',422,'Reversal and system journals cannot be edited manually.');
            $this->access->assertBranch((int)$data['branch_id']);
            $this->drafts->assertOpenPeriod($tenant,$data['posting_date']);
            if(blank($data['journal_number']??null)) $data['journal_number']=$j->journal_number; // blank keeps the allocated number
            abort_if(DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('journal_number',$data['journal_number'])->where('id','!=',$id)->exists(),422,'Journal number already exists.');
            [$lines,$total]=$this->drafts->validateLines($data['lines'],$tenant,strtoupper($data['currency_code']));
            if (!empty($data['assigned_to'])) $this->auth->assertEligible((int)$data['assigned_to'],(int)$data['branch_id']);
            DB::table('acc_journal_entries')->where('id',$id)->where('tenant_id',$tenant)->update([
                'branch_id'=>$data['branch_id'],'journal_number'=>$data['journal_number'],
                'posting_date'=>$data['posting_date'],'document_date'=>$data['document_date'],
                'description'=>$data['description'],'currency_code'=>strtoupper($data['currency_code']),
                'exchange_rate'=>$data['exchange_rate'],'total_debit'=>$total,'total_credit'=>$total,
                'status'=>'draft','assigned_to'=>$data['assigned_to']??null,
                'posting_assignee_id'=>null,'submitted_by'=>null,'submitted_at'=>null,
                'approved_by'=>null,'approved_at'=>null,'rejected_by'=>null,'rejected_at'=>null,'rejection_reason'=>null,
                'updated_at'=>now(),
            ]);
            DB::table('acc_journal_lines')->where('tenant_id',$tenant)->where('journal_entry_id',$id)->delete();
            $this->drafts->insertLines($id,$tenant,$lines,strtoupper($data['currency_code']),(string)$data['exchange_rate']);
            $this->auth->event($id,'draft_updated',(int)($j->assigned_to??0),isset($data['assigned_to'])?(int)$data['assigned_to']:null);
        },3);
    }

    /** Legacy drafts created before the workflow migration have no reliable maker attribution. */
    public function adoptLegacy(int $id,Request $r): void
    {
        $tenant=$this->ready();
        abort_unless($this->auth->manager((int)auth()->id()),403,'Only an institution owner or administrator may adopt legacy drafts.');
        $data=$r->validate(['reason'=>'required|string|min:10|max:1000']);
        DB::transaction(function() use($tenant,$id,$data){
            $j=$this->lock($tenant,$id);$this->requireStatus($j,'draft');
            abort_unless(!$j->created_by,422,'This journal already has a recorded workflow maker.');
            DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('id',$id)
                ->update(['created_by'=>(int)auth()->id(),'updated_at'=>now()]);
            $this->auth->event($id,'legacy_draft_adopted',null,null,
                'Workflow initiator set to adopting manager; original historical creator is unknown. '.$data['reason']);
        },3);
    }

    public function submit(int $id,Request $r): void
    {
        $tenant=$this->ready();
        $data=$r->validate(['assigned_to'=>'required|integer|min:1','posting_assignee_id'=>'nullable|integer|min:1']);
        $isOwner=$this->auth->owner((int)auth()->id());
        $ownerReason=$isOwner ? $this->ownerReason($r) : null;
        DB::transaction(function() use($tenant,$id,$data,$isOwner,$ownerReason) {
            $j=$this->lock($tenant,$id); $this->requireStatus($j,'draft','rejected');
            abort_unless((int)$j->created_by===(int)auth()->id() || $this->auth->manager((int)auth()->id()),403);
            $this->auth->assertEligible((int)$data['assigned_to'],(int)$j->branch_id);
            abort_if(!$isOwner && (int)$data['assigned_to']===(int)$j->created_by,422,'The maker cannot approve their own journal.');
            $cfg=$this->settings(); $mode=$cfg->approval_mode;
            $poster=($mode==='advanced' && $cfg->separate_poster) ? (int)($data['posting_assignee_id']??0) : (int)$data['assigned_to'];
            if ($mode==='advanced' && $cfg->separate_poster) {
                abort_if(!$poster,422,'Select a posting user for the advanced workflow.');
                $this->auth->assertEligible($poster,(int)$j->branch_id,'posting_assignee_id');
                abort_if(!$isOwner && ($poster===(int)$j->created_by || $poster===(int)$data['assigned_to']),422,'The posting user must differ from the maker and approver.');
            }
            $this->validatePosting($j,$tenant,false);
            DB::table('acc_journal_entries')->where('id',$id)->where('tenant_id',$tenant)->update([
                'assigned_to'=>(int)$data['assigned_to'],'posting_assignee_id'=>$poster,
                'workflow_mode'=>$mode,'requires_separate_poster'=>(bool)$cfg->separate_poster,'submitted_by'=>(int)auth()->id(),'submitted_at'=>now(),
                'approved_by'=>null,'approved_at'=>null,'rejected_by'=>null,'rejected_at'=>null,'rejection_reason'=>null,
                'status'=>'pending_approval','updated_at'=>now(),
            ]);
            $this->auth->event($id,'submitted',$j->assigned_to,(int)$data['assigned_to']);
            if ($isOwner) $this->auth->event($id,'owner_submission_override',null,null,$ownerReason);
        },3);
    }

    public function reassign(int $id,Request $r): void
    {
        $tenant=$this->ready();
        abort_unless($this->auth->manager((int)auth()->id()),403,'Only institution owners and tenant administrators can reassign journals.');
        $data=$r->validate(['assigned_to'=>'required|integer|min:1','posting_assignee_id'=>'nullable|integer|min:1','reason'=>'required|string|min:10|max:1000']);
        DB::transaction(function() use($tenant,$id,$data) {
            $j=$this->lock($tenant,$id); $this->requireStatus($j,'draft','rejected','pending_approval','approved');
            if ($j->status==='approved') {
                abort_unless($j->workflow_mode==='advanced' && $j->requires_separate_poster,422,'Approved journal assignment cannot be changed under this workflow.');
                abort_unless(!empty($data['posting_assignee_id']),422,'An approved journal requires a posting assignee.');
                abort_unless((int)$data['assigned_to']===(int)$j->assigned_to,422,'Approved journal approver cannot be changed; reject and resubmit instead.');
            }
            $this->auth->assertEligible((int)$data['assigned_to'],(int)$j->branch_id);
            abort_if(!$this->auth->owner((int)auth()->id()) && (int)$data['assigned_to']===(int)$j->created_by,422,'Maker cannot be the checker.');
            $poster=$j->posting_assignee_id;
            if ($j->workflow_mode==='advanced' && $j->requires_separate_poster && !empty($data['posting_assignee_id'])) {
                $poster=(int)$data['posting_assignee_id'];
                $this->auth->assertEligible($poster,(int)$j->branch_id,'posting_assignee_id');
                abort_if(!$this->auth->owner((int)auth()->id()) && ($poster===(int)$j->created_by || $poster===(int)$data['assigned_to']),422,'Posting user must be different from maker and approver.');
            } elseif ($j->status!=='approved' && !$j->requires_separate_poster) $poster=(int)$data['assigned_to'];
            if ($j->requires_separate_poster) {
                abort_unless($poster && ($this->auth->owner((int)auth()->id()) || ((int)$poster!==(int)$data['assigned_to'] && (int)$poster!==(int)$j->created_by)),422,'Posting user must differ from both maker and checker.');
                $this->auth->assertEligible((int)$poster,(int)$j->branch_id,'posting_assignee_id');
            }
            DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('id',$id)->update([
                'assigned_to'=>(int)$data['assigned_to'],'posting_assignee_id'=>$poster,'updated_at'=>now(),
            ]);
            $this->auth->event($id,'reassigned',$j->assigned_to,(int)$data['assigned_to'],$data['reason'].'; previous poster='.($j->posting_assignee_id??'none').'; new poster='.($poster??'none'));
        },3);
    }

    public function reject(int $id,Request $r): void
    {
        $tenant=$this->ready(); $data=$r->validate(['reason'=>'required|string|min:10|max:2000']);
        DB::transaction(function() use($tenant,$id,$data) {
            $j=$this->lock($tenant,$id); $this->requireStatus($j,'pending_approval');
            abort_unless((int)$j->assigned_to===(int)auth()->id(),403,'Only the assigned checker may reject this journal.');
            $this->auth->assertEligible((int)auth()->id(),(int)$j->branch_id);
            DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('id',$id)->update([
                'status'=>'rejected','rejected_by'=>(int)auth()->id(),'rejected_at'=>now(),
                'rejection_reason'=>$data['reason'],'updated_at'=>now(),
            ]);
            $this->auth->event($id,'rejected',$j->assigned_to,$j->assigned_to,$data['reason']);
        },3);
    }

    public function approve(int $id,Request $r): void
    {
        $tenant=$this->ready();
        $isOwner=$this->auth->owner((int)auth()->id());
        $ownerReason=$isOwner ? $this->ownerReason($r) : null;
        DB::transaction(function() use($tenant,$id,$isOwner,$ownerReason) {
            $j=$this->lock($tenant,$id); $this->requireStatus($j,'pending_approval');
            abort_unless($j->workflow_mode==='advanced',422,'Standard workflow uses Approve & Post.');
            abort_unless($isOwner || (int)$j->assigned_to===(int)auth()->id(),403,'Only the assigned checker can approve.');
            abort_if(!$isOwner && (int)$j->created_by===(int)auth()->id(),403,'Self-approval is prohibited.');
            $this->auth->assertEligible((int)auth()->id(),(int)$j->branch_id);
            $this->validatePosting($j,$tenant,true);
            DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('id',$id)->update([
                'status'=>'approved','approved_by'=>(int)auth()->id(),'approved_at'=>now(),'updated_at'=>now(),
            ]);
            $this->auth->event($id,'approved');
            if ($isOwner) $this->auth->event($id,'owner_approval_override',null,null,$ownerReason);
        },3);
    }

    /** Called inside locked transaction; verifies posted amounts and all ledger controls. */
    private function validatePosting(object $j,int $tenant,bool $lock): array
    {
        $domain=in_array($j->source_module,DomainJournalService::MODULES,true);
        abort_unless($domain || in_array($j->source_module,['manual','accounting'],true),422,'System-generated journals require their source posting engine.');
        if ($j->source_module==='accounting') abort_unless($j->source_type==='reversal_draft',422,'Unsupported accounting journal source.');
        // Account rule: manual journals need manual-posting, non-control accounts; domain journals (and reversals of
        // them) may use control accounts because the accounts come from the institution's GL mapping, not a user.
        $domainAccounts=$domain;
        if ($j->source_type==='reversal_draft') {
            $origin=DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('id',$j->source_id)->value('source_module');
            $domainAccounts=in_array($origin,DomainJournalService::MODULES,true);
        }
        $periodQ=DB::table('acc_fiscal_periods as p')->join('acc_fiscal_years as y',function($x){$x->on('y.id','=','p.fiscal_year_id')->on('y.tenant_id','=','p.tenant_id');})
            ->where('p.tenant_id',$tenant)->where('p.status','open')->where('y.status','open')
            ->where('p.start_date','<=',$j->posting_date)->where('p.end_date','>=',$j->posting_date)
            ->where('y.start_date','<=',$j->posting_date)->where('y.end_date','>=',$j->posting_date)
            ->select('p.id');
        $period=$lock ? $periodQ->lockForUpdate()->get() : $periodQ->get();
        abort_unless($period->count()===1,422,'Posting date must belong to exactly one open fiscal period in an open fiscal year.');
        $lines=DB::table('acc_journal_lines')->where('tenant_id',$tenant)->where('journal_entry_id',$j->id)->orderBy('account_id')->orderBy('id')->get();
        abort_unless($lines->count()>=2 && $lines->count()<=100,422,'Journal requires 2 to 100 lines.');
        $ids=$lines->pluck('account_id')->unique()->sort()->values()->all();
        $accountsQ=DB::table('acc_chart_of_accounts')->where('tenant_id',$tenant)->whereIn('id',$ids)->orderBy('id');
        $accounts=($lock?$accountsQ->lockForUpdate():$accountsQ)->get()->keyBy('id');
        abort_unless($accounts->count()===count($ids),422,'One or more GL accounts do not belong to the institution.');
        $debit='0.0000'; $credit='0.0000'; $baseDebit='0.0000'; $baseCredit='0.0000';
        abort_unless(bccomp((string)$j->exchange_rate,'0',8)>0,422,'Invalid exchange rate.');
        foreach($lines as $line) {
            $account=$accounts[$line->account_id];
            abort_unless($account->status==='active',422,'A GL account is inactive.');
            abort_unless($domainAccounts || ($account->allow_manual_posting && !$account->is_control_account),422,'A GL account is inactive, a control account, or disallows manual posting.');
            abort_unless(!$account->currency_code || strtoupper($account->currency_code)===strtoupper($j->currency_code),422,'GL account currency mismatch.');
            abort_unless(strtoupper($line->currency_code)===strtoupper($j->currency_code),422,'Journal line currency mismatch.');
            $d=(string)$line->debit; $c=(string)$line->credit;
            abort_unless(bccomp($d,'0',4)>=0 && bccomp($c,'0',4)>=0 && ((bccomp($d,'0',4)>0) xor (bccomp($c,'0',4)>0)),422,'Each line must have a positive debit or credit, but not both.');
            $expectedD=bcmul($d,(string)$j->exchange_rate,4); $expectedC=bcmul($c,(string)$j->exchange_rate,4);
            abort_unless(bccomp($expectedD,(string)$line->base_debit,4)===0 && bccomp($expectedC,(string)$line->base_credit,4)===0,422,'Base currency amounts are inconsistent with exchange rate.');
            $debit=bcadd($debit,$d,4); $credit=bcadd($credit,$c,4);
            $baseDebit=bcadd($baseDebit,$expectedD,4); $baseCredit=bcadd($baseCredit,$expectedC,4);
        }
        abort_unless(bccomp($debit,'0',4)>0 && bccomp($debit,$credit,4)===0,422,'Journal is not balanced.');
        abort_unless(bccomp($debit,(string)$j->total_debit,4)===0 && bccomp($credit,(string)$j->total_credit,4)===0,422,'Journal header totals do not match lines.');
        abort_unless(bccomp($baseDebit,$baseCredit,4)===0,422,'Base-currency debits and credits differ after FX precision. Adjust lines or exchange rate before posting.');
        if ($domain) app(DomainJournalService::class)->assertPostable($j,$lines,$tenant);
        return [(int)$period->first()->id,$lines,$accounts];
    }

    public function post(int $id,Request $r): void
    {
        $tenant=$this->ready();
        $isOwner=$this->auth->owner((int)auth()->id());
        $ownerReason=$isOwner ? $this->ownerReason($r) : null;
        DB::transaction(function() use($tenant,$id,$isOwner,$ownerReason) {
            $j=$this->lock($tenant,$id);
            if ($j->requires_separate_poster && !$isOwner) {
                abort_if((int)$j->posting_assignee_id===(int)$j->approved_by,403,'Posting user must be different from approver.');
            }
            if ($j->workflow_mode==='standard') {
                $this->requireStatus($j,'pending_approval');
                abort_unless($isOwner || (int)$j->assigned_to===(int)auth()->id(),403,'Only the assigned checker may approve and post.');
            } else {
                $this->requireStatus($j,'approved');
                abort_unless($isOwner || (int)$j->posting_assignee_id===(int)auth()->id(),403,'Only the assigned posting user may post.');
                abort_unless($j->approved_by && $j->approved_at,422,'Approval is required before posting.');
            }
            abort_if(!$j->created_by || (!$isOwner && (int)$j->created_by===(int)auth()->id()),403,'Maker cannot post their own journal.');
            $this->auth->assertEligible((int)auth()->id(),(int)$j->branch_id);
            if ($j->source_type==='reversal_draft') {
                $original=DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('id',$j->source_id)->lockForUpdate()->first();
                abort_unless($original && $original->status==='posted' && !$original->reversed_by_id,422,'Original journal has already been reversed or is not posted.');
            }
            [$period,$lines,$accounts]=$this->validatePosting($j,$tenant,true);
            $sums=[];
            foreach($lines as $line){
                $aid=(int)$line->account_id;
                if(!isset($sums[$aid])) $sums[$aid]=['debit'=>'0.0000','credit'=>'0.0000'];
                $sums[$aid]['debit']=bcadd($sums[$aid]['debit'],(string)$line->base_debit,4);
                $sums[$aid]['credit']=bcadd($sums[$aid]['credit'],(string)$line->base_credit,4);
            }
            ksort($sums,SORT_NUMERIC);
            foreach($sums as $aid=>$change){
                $q=DB::table('acc_account_balances')->where('tenant_id',$tenant)->where('account_id',$aid)
                    ->where('branch_id',$j->branch_id)->where('fiscal_period_id',$period);
                $b=$q->lockForUpdate()->first();
                $openD=$b?(string)$b->opening_debit:'0.0000'; $openC=$b?(string)$b->opening_credit:'0.0000';
                $periodD=bcadd($b?(string)$b->period_debit:'0.0000',$change['debit'],4);
                $periodC=bcadd($b?(string)$b->period_credit:'0.0000',$change['credit'],4);
                $net=bcsub(bcadd($openD,$periodD,4),bcadd($openC,$periodC,4),4);
                $closingD=bccomp($net,'0',4)>=0?$net:'0.0000';
                $closingC=bccomp($net,'0',4)<0?bcsub('0.0000',$net,4):'0.0000';
                $payload=['period_debit'=>$periodD,'period_credit'=>$periodC,'closing_debit'=>$closingD,'closing_credit'=>$closingC,'updated_at'=>now()];
                if ($b) $q->update($payload);
                else DB::table('acc_account_balances')->insert(array_merge($payload,[
                    'tenant_id'=>$tenant,'account_id'=>$aid,'branch_id'=>$j->branch_id,'fiscal_period_id'=>$period,
                    'opening_debit'=>'0.0000','opening_credit'=>'0.0000','created_at'=>now(),
                ]));
            }
            $change=['status'=>'posted','posted_by'=>(int)auth()->id(),'posted_at'=>now(),'updated_at'=>now()];
            if ($j->requires_separate_poster && !$isOwner) {
                abort_if((int)$j->posting_assignee_id===(int)$j->approved_by,403,'Posting user must be different from approver.');
            }
            if ($j->workflow_mode==='standard') { $change['approved_by']=(int)auth()->id(); $change['approved_at']=now(); }
            DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('id',$id)->update($change);
            if ($j->source_type==='reversal_draft') {
                DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('id',$j->source_id)->update(['reversed_by_id'=>$id,'updated_at'=>now()]);
            }
            $this->auth->event($id,'posted',null,null,'Fiscal period '.$period.'; branch '.$j->branch_id);
            if ($isOwner) $this->auth->event($id,'owner_posting_override',null,null,$ownerReason);
            if ($j->source_module==='settlement') app(\App\Services\Settlement\SettlementService::class)->journalPosted($j);
        },3);
        // Outside the posting transaction: completing the business record must never roll back a posted journal.
        $posted=DB::table('acc_journal_entries')->where('tenant_id',$tenant)->where('id',$id)->first();
        if ($posted && $posted->source_module==='settlement') app(\App\Services\Settlement\SettlementService::class)->completeAfterPosting($posted);
        if ($posted && ($posted->source_module==='loans' || $posted->source_type==='reversal_draft')) \App\Services\Loans\LoanJournalHooks::afterPosting($posted);
        if ($posted && ($posted->source_module==='savings' || $posted->source_type==='reversal_draft')) \App\Services\Savings\SavingsJournalHooks::afterPosting($posted);
    }
}
