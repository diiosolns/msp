<?php
namespace App\Services\Payments;
use App\Models\Payments\PayMethod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class PaymentMethodService
{
    public function __construct(private readonly PaymentsAccess $a) {}
    public function create(array $data): PayMethod
    {
        $this->a->write('payments.methods.create');$this->a->transactionalTables(['pay_methods']);
        return DB::transaction(function()use($data){
            // Blank code: the next number from the payment method Number sequence (kept as generated).
            if(blank($data['code']??null)) $data['code']=app(\App\Services\Tenancy\ReferenceNumberGenerator::class)->next($this->a->tenant(),'payment_method');
            else $data['code']=strtoupper($data['code']);
            if(PayMethod::where('tenant_id',$this->a->tenant())->where('code',$data['code'])->exists())throw ValidationException::withMessages(['code'=>'Code is already in use.']);
            $record=PayMethod::create(['tenant_id'=>$this->a->tenant(),'code'=>$data['code'],'name'=>$data['name'],'method_type'=>$data['method_type'],'enabled'=>(bool)($data['enabled']??false),'configuration'=>null]);
            $this->a->audit('payment.method.created','pay_methods',$record->id,[],['code'=>$record->code]);return $record;
        },3);
    }
    public function update(PayMethod $record,array $data): PayMethod
    {
        $this->a->write('payments.methods.update');$this->a->transactionalTables(['pay_methods']);
        return DB::transaction(function()use($record,$data){
            $record=PayMethod::where('tenant_id',$this->a->tenant())->lockForUpdate()->findOrFail($record->id);
            $data['code']=blank($data['code']??null)?$record->code:strtoupper($data['code']); // blank keeps the current code
            if(PayMethod::where('tenant_id',$this->a->tenant())->where('code',$data['code'])->where('id','!=',$record->id)->exists())throw ValidationException::withMessages(['code'=>'Code is already in use.']);
            $before=$record->only(['code','name','method_type','enabled']);
            $record->update(['code'=>$data['code'],'name'=>$data['name'],'method_type'=>$data['method_type'],'enabled'=>(bool)($data['enabled']??false)]);
            $this->a->audit('payment.method.updated','pay_methods',$record->id,$before,$record->only(['code','name','method_type','enabled']));return $record;
        },3);
    }
}
