<?php
namespace App\Services\Payments;
use App\Models\Payments\PayWebhookEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class PaymentWebhookService
{
    public function __construct(private readonly PaymentsAccess $a) {}
    /** Gateway integration entry point; validate raw body signature BEFORE decoding and calling this method. */
    public function ingestVerified(string $provider,string $eventId,string $type,array $payload,int $integrationId,callable $verifySignature): PayWebhookEvent
    {
        $this->a->transactionalTables(['pay_webhook_events']);
        if(!$verifySignature())throw ValidationException::withMessages(['signature'=>'Webhook signature invalid.']);
        return DB::transaction(function()use($provider,$eventId,$type,$payload,$integrationId){
            abort_unless(DB::table('tenant_integrations')->where('tenant_id',$this->a->tenant())->where('id',$integrationId)->exists(),422,'Integration is not in this tenant.');
            $existing=PayWebhookEvent::where('tenant_id',$this->a->tenant())->where('provider',$provider)->where('provider_event_id',$eventId)->first();
            if($existing)return $existing;
            $event=PayWebhookEvent::create(['tenant_id'=>$this->a->tenant(),'integration_id'=>$integrationId,'provider'=>$provider,
                'provider_event_id'=>$eventId,'event_type'=>$type,'signature_valid'=>true,'payload'=>$payload,'received_at'=>now(),
                'processing_status'=>'pending','processed_at'=>null]);
            $this->a->audit('payment.webhook.received','pay_webhook_events',$event->id,[],['provider'=>$provider,'event_type'=>$type]);return $event;
        },3);
    }
    /** Processor must independently verify provider status and match payment identity before invoking transaction completion. */
    public function markProcessed(PayWebhookEvent $event,bool $success,?string $reason=null): PayWebhookEvent
    {
        $this->a->transactionalTables(['pay_webhook_events']);
        return DB::transaction(function()use($event,$success,$reason){
            $e=PayWebhookEvent::where('tenant_id',$this->a->tenant())->lockForUpdate()->findOrFail($event->id);
            if(!$e->signature_valid)throw ValidationException::withMessages(['signature'=>'Cannot process an invalid signature.']);
            $e->update(['processing_status'=>$success?'processed':'failed','processed_at'=>now(),'failure_reason'=>$success?null:$reason]);
            $this->a->audit('payment.webhook.processed','pay_webhook_events',$e->id,[],['status'=>$e->processing_status]);return $e;
        },3);
    }
}
