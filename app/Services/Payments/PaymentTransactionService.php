<?php
namespace App\Services\Payments;
use App\Models\Payments\{PayTransaction,PayMethod};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
final class PaymentTransactionService
{
    public function __construct(private readonly PaymentsAccess $a) {}
    /** Create a payment instruction only. Do not infer gateway success from a user-submitted form. */
    public function initiate(array $data): PayTransaction
    {
        $this->a->write('payments.create');$this->a->branch((int)$data['branch_id']);$this->a->transactionalTables(['pay_transactions','pay_methods']);
        $amount=PaymentMoney::units($data['amount']);$fee=PaymentMoney::units($data['fee_amount']??'0');
        if($amount<=0||$fee<0)throw ValidationException::withMessages(['amount'=>'Amount must be positive; fee must not be negative.']);
        return DB::transaction(function()use($data){
            $tenant=$this->a->tenant();
            if(!empty($data['method_id'])){
                $method=PayMethod::where('tenant_id',$tenant)->where('enabled',true)->findOrFail($data['method_id']);
            }
            if(!empty($data['idempotency_key'])){
                $existing=PayTransaction::where('tenant_id',$tenant)->where('idempotency_key',$data['idempotency_key'])->first();
                if($existing)throw ValidationException::withMessages(['idempotency_key'=>'An instruction with this key already exists.']);
            }
            if(!empty($data['client_id'])){
                abort_unless(DB::table('client_profiles')->where('tenant_id',$tenant)->where('branch_id',$data['branch_id'])->where('id',$data['client_id'])->exists(),422,'Client is not in the selected branch.');
            }
            $uuid=(string)Str::uuid();
            $tx=PayTransaction::create(['tenant_id'=>$tenant,'branch_id'=>$data['branch_id'],'uuid'=>$uuid,'transaction_number'=>'PENDING-'.$uuid,
                'method_id'=>$data['method_id']??null,'provider'=>$data['provider']??null,'provider_reference'=>null,
                'direction'=>$data['direction'],'purpose'=>$data['purpose'],'source_type'=>$data['source_type']??null,'source_id'=>$data['source_id']??null,
                'client_id'=>$data['client_id']??null,'amount'=>PaymentMoney::format(PaymentMoney::units($data['amount'])),
                'currency_code'=>strtoupper($data['currency_code']),'fee_amount'=>PaymentMoney::format(PaymentMoney::units($data['fee_amount']??'0')),
                'status'=>'pending','idempotency_key'=>$data['idempotency_key']??null,'initiated_at'=>now(),'completed_at'=>null,'raw_metadata'=>null]);
            $tx->transaction_number=app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int)$tenant,'payment');$tx->save();
            $this->a->audit('payment.initiated','pay_transactions',$tx->id,[],['number'=>$tx->transaction_number,'status'=>'pending']);return $tx;
        },3);
    }
    /** Trusted integration only. Never expose as an unauthenticated or user-facing status-update endpoint. */
    public function confirmFromProvider(PayTransaction $payment,string $providerReference,array $verifiedEvidence): PayTransaction
    {
        $this->a->transactionalTables(['pay_transactions']);
        if(($verifiedEvidence['verified']??false)!==true)throw ValidationException::withMessages(['verification'=>'Independent provider verification required.']);
        return DB::transaction(function()use($payment,$providerReference,$verifiedEvidence){
            $p=PayTransaction::where('tenant_id',$this->a->tenant())->lockForUpdate()->findOrFail($payment->id);
            if($p->status==='completed'){
                if($p->provider_reference===$providerReference)return $p;
                throw ValidationException::withMessages(['provider_reference'=>'Conflicting completion reference.']);
            }
            if(!in_array($p->status,['pending','processing'],true))throw ValidationException::withMessages(['status'=>'Only pending or processing transactions can complete.']);
            foreach(['amount','currency_code','direction'] as $field){
                if(!array_key_exists($field,$verifiedEvidence))throw ValidationException::withMessages(['verification'=>"Verified {$field} is required."]);
            }
            if(PaymentMoney::units($verifiedEvidence['amount'])!==PaymentMoney::units($p->amount)||strtoupper($verifiedEvidence['currency_code'])!==strtoupper($p->currency_code)||$verifiedEvidence['direction']!==$p->direction)
                throw ValidationException::withMessages(['verification'=>'Verified payment details do not match the instruction.']);
            if(PayTransaction::where('tenant_id',$this->a->tenant())->where('provider',$p->provider)->where('provider_reference',$providerReference)->where('id','!=',$p->id)->exists())
                throw ValidationException::withMessages(['provider_reference'=>'Provider reference already assigned to another transaction.']);
            $p->update(['status'=>'completed','provider_reference'=>$providerReference,'completed_at'=>now(),'failure_reason'=>null]);
            $this->a->audit('payment.completed','pay_transactions',$p->id,['status'=>'pending'],['status'=>'completed','provider_reference'=>$providerReference]);return $p;
        },3);
    }
    public function markFailedFromProvider(PayTransaction $payment,string $reason,array $evidence): PayTransaction
    {
        $this->a->transactionalTables(['pay_transactions']);
        if(($evidence['verified']??false)!==true)throw ValidationException::withMessages(['verification'=>'Verified provider failure required.']);
        return DB::transaction(function()use($payment,$reason){
            $p=PayTransaction::where('tenant_id',$this->a->tenant())->lockForUpdate()->findOrFail($payment->id);
            if(!in_array($p->status,['pending','processing'],true))throw ValidationException::withMessages(['status'=>'Transaction is not pending.']);
            $p->update(['status'=>'failed','failure_reason'=>$reason]);$this->a->audit('payment.failed','pay_transactions',$p->id,[],['reason'=>$reason]);return $p;
        },3);
    }
}
