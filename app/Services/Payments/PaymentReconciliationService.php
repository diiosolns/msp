<?php
namespace App\Services\Payments;
use App\Models\Payments\{PayReconciliation,PayReconciliationLine,PayTransaction};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class PaymentReconciliationService
{
    public function __construct(private readonly PaymentsAccess $a) {}
    /** Provider statement is externally verified; never assume internal transactions prove settlement. */
    public function prepare(array $data,array $statementLines): PayReconciliation
    {
        $this->a->write('payments.reconciliations.create');$this->a->transactionalTables(['pay_reconciliations','pay_reconciliation_lines','pay_transactions']);
        if(!$statementLines)throw ValidationException::withMessages(['statement'=>'At least one provider statement line is required.']);
        return DB::transaction(function()use($data,$statementLines){
            $tenant=$this->a->tenant();$expected=0;$settled=0;$rows=[];$seen=[];
            foreach($statementLines as $i=>$line){
                $ref=trim((string)($line['provider_reference']??''));
                if($ref===''||strlen($ref)>255||isset($seen[$ref]))throw ValidationException::withMessages(['statement'=>"Invalid or repeated provider reference on line ".($i+1)]);
                $seen[$ref]=true;$providerAmount=PaymentMoney::units($line['provider_amount']??'');
                if($providerAmount<0)throw ValidationException::withMessages(['statement'=>'Provider amounts cannot be negative.']);
                $tx=$this->a->transactions(PayTransaction::query())->where('provider',$data['provider'])->where('provider_reference',$ref)->first();
                $internal=$tx?PaymentMoney::units($tx->amount):0;
                $rows[]=['payment_transaction_id'=>$tx?->id,'provider_reference'=>$ref,'provider_amount'=>PaymentMoney::format($providerAmount),
                    'internal_amount'=>PaymentMoney::format($internal),'difference'=>PaymentMoney::format($providerAmount-$internal),
                    'match_status'=>$tx&&$tx->status==='completed'&&$internal===$providerAmount?'matched':($tx?'mismatch':'unmatched')];
                $settled+=$providerAmount;$expected+=$internal;
            }
            $rec=PayReconciliation::create(['tenant_id'=>$tenant,'provider'=>$data['provider'],'reconciliation_date'=>$data['reconciliation_date'],
                'expected_amount'=>PaymentMoney::format($expected),'settled_amount'=>PaymentMoney::format($settled),
                'difference'=>PaymentMoney::format($settled-$expected),'status'=>'pending_review','prepared_by'=>auth()->id()]);
            foreach($rows as $row)PayReconciliationLine::create(['tenant_id'=>$tenant,'reconciliation_id'=>$rec->id]+$row);
            $this->a->audit('payment.reconciliation.prepared','pay_reconciliations',$rec->id,[],['lines'=>count($rows),'difference'=>$rec->difference]);return $rec;
        },3);
    }
    public function approve(PayReconciliation $rec): PayReconciliation
    {
        $this->a->approve('payments.reconciliations.approve');$this->a->transactionalTables(['pay_reconciliations','pay_reconciliation_lines']);
        return DB::transaction(function()use($rec){
            $r=PayReconciliation::where('tenant_id',$this->a->tenant())->lockForUpdate()->findOrFail($rec->id);
            if($r->status!=='pending_review')throw ValidationException::withMessages(['status'=>'Reconciliation is not awaiting review.']);
            if((int)$r->prepared_by===(int)auth()->id())throw ValidationException::withMessages(['approved_by'=>'Preparer cannot approve their own reconciliation.']);
            if(PaymentMoney::units($r->difference)!==0||$r->payReconciliationLines()->where('match_status','!=','matched')->exists())
                throw ValidationException::withMessages(['difference'=>'Resolve all mismatches and differences before approval.']);
            $r->update(['status'=>'approved','approved_by'=>auth()->id()]);$this->a->audit('payment.reconciliation.approved','pay_reconciliations',$r->id,[],['status'=>'approved']);return $r;
        },3);
    }
}
