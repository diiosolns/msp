<?php
namespace App\Services\Payments;
use App\Models\Payments\{PayRefund,PayTransaction};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class PaymentRefundService
{
    public function __construct(private readonly PaymentsAccess $a) {}
    public function request(array $data): PayRefund
    {
        $this->a->write('payments.refunds.create');$this->a->transactionalTables(['pay_refunds','pay_transactions']);
        return DB::transaction(function()use($data){
            $p=$this->a->transactions(PayTransaction::query())->lockForUpdate()->findOrFail($data['payment_transaction_id']);
            if($p->status!=='completed')throw ValidationException::withMessages(['payment_transaction_id'=>'Only completed payments can be refunded.']);
            $amount=PaymentMoney::units($data['amount']);
            $used=PayRefund::where('tenant_id',$this->a->tenant())->where('payment_transaction_id',$p->id)->whereIn('status',['pending','approved','processing','completed'])->get()->sum(fn($r)=>PaymentMoney::units($r->amount));
            if($amount<=0||$amount+$used>PaymentMoney::units($p->amount))throw ValidationException::withMessages(['amount'=>'Amount exceeds the refundable balance.']);
            $r=PayRefund::create(['tenant_id'=>$this->a->tenant(),'payment_transaction_id'=>$p->id,'refund_reference'=>'TMP-'.\Illuminate\Support\Str::uuid(),
                'amount'=>PaymentMoney::format($amount),'reason'=>$data['reason']??null,'status'=>'pending','requested_by'=>auth()->id()]);
            $r->refund_reference=app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next((int)$r->tenant_id,'payment_refund');$r->save();
            $this->a->audit('payment.refund.requested','pay_refunds',$r->id,[],['amount'=>$r->amount]);return $r;
        },3);
    }
    public function decide(PayRefund $refund,bool $approve): PayRefund
    {
        $this->a->approve('payments.refunds.decide');$this->a->transactionalTables(['pay_refunds']);
        return DB::transaction(function()use($refund,$approve){
            $r=PayRefund::where('tenant_id',$this->a->tenant())->lockForUpdate()->findOrFail($refund->id);
            $this->a->transactions(PayTransaction::query())->findOrFail($r->payment_transaction_id);
            if($r->status!=='pending')throw ValidationException::withMessages(['status'=>'Only pending refunds can be decided.']);
            if((int)$r->requested_by===(int)auth()->id())throw ValidationException::withMessages(['approved_by'=>'Requester cannot approve their own refund.']);
            $r->update(['status'=>$approve?'approved':'rejected','approved_by'=>auth()->id(),'decided_at'=>now()]);
            $this->a->audit('payment.refund.decided','pay_refunds',$r->id,[],['status'=>$r->status]);return $r;
        },3);
    }
    /** Integration-only: call after provider verifies that funds were actually returned. */
    public function confirmFromProvider(PayRefund $refund,array $evidence): PayRefund
    {
        if(($evidence['verified']??false)!==true)throw ValidationException::withMessages(['verification'=>'Verified refund settlement required.']);
        $this->a->transactionalTables(['pay_refunds']);
        return DB::transaction(function()use($refund,$evidence){
            $r=PayRefund::where('tenant_id',$this->a->tenant())->lockForUpdate()->findOrFail($refund->id);
            $p=$this->a->transactions(PayTransaction::query())->findOrFail($r->payment_transaction_id);
            if($r->status==='completed')return $r;
            if(!in_array($r->status,['approved','processing'],true))throw ValidationException::withMessages(['status'=>'Refund must be approved before settlement.']);
            if(PaymentMoney::units($evidence['amount']??'0')!==PaymentMoney::units($r->amount)||strtoupper($evidence['currency_code']??'')!==strtoupper($p->currency_code))
                throw ValidationException::withMessages(['verification'=>'Refund settlement amount/currency mismatch.']);
            $r->update(['status'=>'completed','processed_at'=>now()]);$this->a->audit('payment.refund.completed','pay_refunds',$r->id,[],['status'=>'completed']);return $r;
        },3);
    }
}
