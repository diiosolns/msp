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
    /**
     * Phase 5: records a callback the integration's adapter has verified. The tenant comes from the integration
     * (trusted integration context), never from the payload. A redelivery with the same event id and identical
     * body is a duplicate; the same event id with a different body is a conflict and is never processed.
     *
     * @return array{event:PayWebhookEvent,state:string} state new|duplicate|conflict
     */
    public function receive(\App\Models\Tenancy\TenantIntegration $integration,\App\Services\Settlement\VerifiedProviderEvent $verified,string $rawBody,array $payload): array
    {
        $this->a->transactionalTables(['pay_webhook_events']);
        $hash=hash('sha256',$rawBody);
        return DB::transaction(function()use($integration,$verified,$hash,$payload){
            abort_unless((int)$integration->tenant_id===$this->a->tenant(),403,'Integration tenant mismatch.');
            $existing=PayWebhookEvent::where('tenant_id',$this->a->tenant())->where('provider',$integration->provider)
                ->where('provider_event_id',$verified->eventId)->lockForUpdate()->first();
            if($existing){
                DB::table('pay_webhook_events')->where('id',$existing->id)->update(['delivery_count'=>DB::raw('delivery_count + 1'),'last_received_at'=>now(),'updated_at'=>now()]);
                $state=$existing->raw_body_sha256!==null && !hash_equals((string)$existing->raw_body_sha256,$hash)?'conflict':'duplicate';
                if($state==='conflict')$this->a->audit('payment.webhook.conflicting_redelivery','pay_webhook_events',$existing->id,[],['event'=>$verified->eventId]);
                return ['event'=>$existing->fresh(),'state'=>$state];
            }
            $event=PayWebhookEvent::create(['tenant_id'=>$this->a->tenant(),'integration_id'=>$integration->id,'provider'=>$integration->provider,
                'provider_event_id'=>$verified->eventId,'event_type'=>$verified->type,'signature_valid'=>true,'payload'=>$payload,'received_at'=>now(),
                'processing_status'=>'pending','processed_at'=>null]);
            DB::table('pay_webhook_events')->where('id',$event->id)->update(['raw_body_sha256'=>$hash,'delivery_count'=>1,'last_received_at'=>now()]);
            $this->a->audit('payment.webhook.received','pay_webhook_events',$event->id,[],['provider'=>$integration->provider,'event_type'=>$verified->type]);
            return ['event'=>$event->fresh(),'state'=>'new'];
        },3);
    }
    /** @param array{status:string,reason:?string,payment_id:?int} $outcome */
    public function recordOutcome(PayWebhookEvent $event,array $outcome): void
    {
        DB::table('pay_webhook_events')->where('tenant_id',$this->a->tenant())->where('id',$event->id)->update([
            'processing_status'=>$outcome['status'],'processed_at'=>now(),'failure_reason'=>$outcome['reason'],
            'payment_transaction_id'=>$outcome['payment_id'],'updated_at'=>now()]);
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
