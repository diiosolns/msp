<?php
namespace App\Services\Notifications;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

final class NotificationMessageService
{
    public function __construct(private readonly NotificationAccess $access, private readonly NotificationTemplateService $templates) {}
    public function tenantId(): int { return $this->access->tenantId(); }
    public function view(?string $channel): void { $this->access->view($channel ? 'notifications.'.$channel.'.view' : 'notifications.view'); }
    public function manage(?string $channel): void
    {
        // Composing needs notifications.create; a fixed-channel composer also needs that channel's send code.
        $this->access->manage('notifications.create');
        if ($channel) $this->access->manage('notifications.'.$channel.'.send');
    }
    public function find(int $id): object
    { return DB::table('notif_messages')->where('tenant_id',$this->tenantId())->where('id',$id)->first() ?? abort(404); }
    public function list(Request $request, ?string $channel = null): array
    {
        $filters=$request->validate(['q'=>'nullable|string|max:150','channel'=>'nullable|in:email,sms','status'=>'nullable|in:queued,scheduled,processing,sent,delivered,failed,cancelled','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d','per_page'=>'nullable|in:10,25,50,100']);
        if (!empty($filters['from']) && !empty($filters['to']) && $filters['from'] > $filters['to']) throw ValidationException::withMessages(['to'=>'End date must not precede start date.']);
        $q=DB::table('notif_messages as m')->leftJoin('notif_templates as t',function($join){$join->on('t.id','=','m.template_id')->on('t.tenant_id','=','m.tenant_id');})
            ->where('m.tenant_id',$this->tenantId())->select('m.*','t.code as template_code');
        if ($channel) $q->where('m.channel',$channel);
        elseif (!empty($filters['channel'])) $q->where('m.channel',$filters['channel']);
        if (!empty($filters['status'])) $q->where('m.status',$filters['status']);
        if (!empty($filters['q'])) $q->where(fn($x)=>$x->where('m.recipient','like','%'.$filters['q'].'%')->orWhere('m.subject','like','%'.$filters['q'].'%')->orWhere('m.body','like','%'.$filters['q'].'%'));
        if (!empty($filters['from'])) $q->whereDate('m.created_at','>=',$filters['from']);
        if (!empty($filters['to'])) $q->whereDate('m.created_at','<=',$filters['to']);
        return ['messages'=>$q->orderByDesc('m.id')->paginate((int)($filters['per_page']??25))->withQueryString(),'filters'=>$filters,'channel'=>$channel];
    }
    public function validate(Request $request, ?string $forcedChannel = null): array
    {
        $data=$request->validate([
            'channel'=>'required|in:email,sms','recipient'=>'required|string|max:255','subject'=>'nullable|string|max:255','body'=>'nullable|string|max:20000',
            'template_id'=>'nullable|integer|min:1','variables'=>'nullable|string|max:10000','user_id'=>'nullable|integer|min:1',
            'scheduled_at'=>'nullable|date|after:now',
        ]);
        if ($forcedChannel && $data['channel']!==$forcedChannel) throw ValidationException::withMessages(['channel'=>'Channel mismatch.']);
        $recipient=trim($data['recipient']);
        if ($data['channel']==='email' && !filter_var($recipient,FILTER_VALIDATE_EMAIL)) throw ValidationException::withMessages(['recipient'=>'Enter a valid email address.']);
        if ($data['channel']==='sms' && !preg_match('/^\+[1-9][0-9]{7,14}$/',$recipient)) throw ValidationException::withMessages(['recipient'=>'Enter a phone number in E.164 format (e.g. +255712345678).']);
        if (!empty($data['user_id'])) $this->access->user((int)$data['user_id']);
        if (!empty($data['template_id'])) {
            $template=$this->templates->find((int)$data['template_id']);
            if (!$template->enabled || $template->channel!==$data['channel']) throw ValidationException::withMessages(['template_id'=>'Select an enabled template for this channel.']);
            try { $values=trim((string)($data['variables']??''))===''?[]:json_decode($data['variables'],true,512,JSON_THROW_ON_ERROR); }
            catch (\JsonException $e) { throw ValidationException::withMessages(['variables'=>'Variables must be a JSON object.']); }
            if (!is_array($values) || array_is_list($values) && $values !== []) throw ValidationException::withMessages(['variables'=>'Variables must be a JSON object keyed by variable name.']);
            $rendered=$this->templates->render($template,$values);
            $data['subject']=$rendered['subject']; $data['body']=$rendered['body'];
        }
        if (empty($data['body'])) throw ValidationException::withMessages(['body'=>'Message body is required unless a template supplies it.']);
        if ($data['channel']==='email' && empty($data['subject'])) throw ValidationException::withMessages(['subject'=>'Email subject is required.']);
        return ['channel'=>$data['channel'],'recipient'=>$recipient,'subject'=>$data['channel']==='email'?($data['subject']??null):null,'body'=>$data['body'],
            'template_id'=>$data['template_id']??null,'user_id'=>$data['user_id']??null,'scheduled_at'=>$data['scheduled_at']??null];
    }
    public function create(array $data): int
    {
        $this->manage(in_array($data['channel']??null,['email','sms'],true) ? $data['channel'] : null); $this->access->assertTransactional(['notif_messages']);
        return DB::transaction(function() use ($data){
            $id=(int)DB::table('notif_messages')->insertGetId(['tenant_id'=>$this->tenantId(),'client_id'=>null,'reference_type'=>null,'reference_id'=>null,
                'status'=>!empty($data['scheduled_at'])?'scheduled':'queued','sent_at'=>null,'failure_reason'=>null,'created_at'=>now(),'updated_at'=>now()]+$data);
            $this->access->audit('communications.message.queued','notif_messages',$id,[],(array)$this->find($id));
            return $id;
        });
    }
    public function cancel(int $id): void
    {
        $this->access->manage('notifications.cancel'); $this->access->assertTransactional(['notif_messages']);
        DB::transaction(function() use($id){
            $message=DB::table('notif_messages')->where('tenant_id',$this->tenantId())->where('id',$id)->lockForUpdate()->first()??abort(404);
            if (!in_array($message->status,['queued','scheduled'],true)) throw ValidationException::withMessages(['status'=>'Only pending messages can be cancelled.']);
            DB::table('notif_messages')->where('id',$id)->where('tenant_id',$this->tenantId())->update(['status'=>'cancelled','updated_at'=>now()]);
            $this->access->audit('communications.message.cancelled','notif_messages',$id,(array)$message,(array)$this->find($id));
        });
    }
    /**
     * D-43: a person may send a failed message again. When the outcome of the last attempt is unknown (a timeout
     * after the request left, or a worker that died while sending) the recipient may already have it, so the
     * person must confirm that they checked the provider log and give a reason; the resend is audited separately.
     * Automatic retries stay limited to attempts the provider certainly did not accept.
     */
    public function retry(int $id, array $input = []): void
    {
        $this->access->manage('notifications.retry'); $this->access->assertTransactional(['notif_messages']);
        DB::transaction(function() use($id,$input){
            $message=DB::table('notif_messages')->where('tenant_id',$this->tenantId())->where('id',$id)->lockForUpdate()->first()??abort(404);
            if ($message->status!=='failed') throw ValidationException::withMessages(['status'=>'Only failed messages can be retried.']);
            $unknown=self::deliveryUnknown($message); $reason=null;
            if ($unknown) {
                $reason=trim((string)($input['resend_reason']??''));
                $errors=[];
                if (!filter_var($input['confirm_unknown']??false, FILTER_VALIDATE_BOOLEAN)) $errors['confirm_unknown']='Confirm that you checked the provider log and the recipient did not receive this message.';
                if (mb_strlen($reason)<10 || mb_strlen($reason)>500) $errors['resend_reason']='Give a reason for resending (10 to 500 characters).';
                if ($errors) throw ValidationException::withMessages($errors);
            }
            DB::table('notif_messages')->where('id',$id)->where('tenant_id',$this->tenantId())->update(['status'=>'queued','scheduled_at'=>null,'failure_reason'=>null,'updated_at'=>now()]);
            $after=(array)$this->find($id);
            if ($unknown) $after+=['resend_reason'=>$reason,'previous_outcome'=>'unknown'];
            $this->access->audit($unknown?'communications.message.resent_unknown':'communications.message.retried','notif_messages',$id,(array)$message,$after);
        });
    }

    /** True when a failed message may already have reached the recipient (D-43). */
    public static function deliveryUnknown(object $message): bool
    {
        return $message->status==='failed' && str_contains(strtolower((string)$message->failure_reason), 'delivery is unknown');
    }
    /** Called from the scheduled command; claims a message atomically to avoid duplicate workers. */
    public function dispatch(int $tenantId, int $id): bool
    {
        $this->access->assertTransactional(['notif_messages','notif_delivery_logs']);
        $claimed=DB::table('notif_messages')->where('id',$id)->where('tenant_id',$tenantId)
            ->whereIn('status',['queued','scheduled'])->where(fn($q)=>$q->whereNull('scheduled_at')->orWhere('scheduled_at','<=',now()))
            ->update(['status'=>'processing','updated_at'=>now()]);
        if (!$claimed) return false;
        $m=DB::table('notif_messages')->where('id',$id)->where('tenant_id',$tenantId)->first();
        $attempt=(int)DB::table('notif_delivery_logs')->where('tenant_id',$tenantId)->where('message_id',$id)->max('attempt_number')+1;
        $provider=$m->channel==='email'?'laravel-mail':(string)config('communications.sms.provider','sms-http');
        $status='sent'; $code=null; $providerId=null; $payload=null; $failure=null; $retryAt=null;
        try {
            if ($m->channel==='email') {
                Mail::raw($m->body, function($mail) use($m){$mail->to($m->recipient)->subject($m->subject??'Notification');});
                $payload=json_encode(['accepted_by'=>'laravel-mail','delivery_confirmed'=>false]);
            } elseif ($m->channel==='sms') {
                $url=(string)config('communications.sms.url',''); $token=(string)config('communications.sms.token','');
                if (!$url || !str_starts_with(strtolower($url),'https://')) throw new \RuntimeException('SMS HTTPS provider endpoint is not configured.');
                if (!$token) throw new \RuntimeException('SMS provider token is not configured.');
                $response=Http::timeout(15)->withToken($token)->acceptJson()->post($url,['to'=>$m->recipient,'message'=>$m->body]);
                $code=(string)$response->status();
                $json=$response->json();
                if (!$response->successful() || (is_array($json) && ($json['success']??true)===false)) throw new ProviderRejected('SMS gateway rejected request (HTTP '.$code.').', $response->status());
                $providerId=is_array($json)?(string)($json['message_id']??$json['id']??''):null;
                $payload=json_encode(['http_status'=>$response->status(),'provider_message_id'=>$providerId,'delivery_confirmed'=>false]);
            } else throw new \RuntimeException('Unsupported message channel.');
        } catch(Throwable $e) {
            $status='failed'; $failure=mb_substr($e->getMessage(),0,900);
            $retryable=self::notAccepted($e);
            $unknown=!$retryable && self::outcomeUnknown($e);
            if ($unknown) $failure='Delivery is unknown: '.$failure.' The provider may have received it; check its log for this recipient before resending.';
            $payload=json_encode(['error_type'=>class_basename($e),'message'=>'Provider submission failed','retryable'=>$retryable,
                'outcome'=>$retryable?'not_accepted':($unknown?'unknown':'rejected')]);
            $backoff=(array)config('communications.retry.backoff_minutes',[5,15,60]);
            if ($retryable && $attempt < max(1,(int)config('communications.retry.max_attempts',3))) {
                $retryAt=now()->addMinutes((int)($backoff[$attempt-1] ?? end($backoff) ?: 60));
            }
        }
        DB::transaction(function() use($tenantId,$id,$attempt,$provider,$status,$code,$providerId,$payload,$failure,$retryAt){
            DB::table('notif_delivery_logs')->insert(['tenant_id'=>$tenantId,'message_id'=>$id,'provider'=>$provider,'provider_message_id'=>$providerId ?: null,
                'attempt_number'=>$attempt,'response_code'=>$code,'response_payload'=>$payload,'delivered_at'=>null,'status'=>$status,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('notif_messages')->where('tenant_id',$tenantId)->where('id',$id)->where('status','processing')->update($retryAt ? [
                // The provider certainly did not take it: queue the next attempt after a backoff.
                'status'=>'scheduled','scheduled_at'=>$retryAt,'failure_reason'=>'Attempt '.$attempt.' not accepted: '.$failure.' Next attempt at '.$retryAt->toDateTimeString().'.','updated_at'=>now(),
            ] : [
                'status'=>$status,'sent_at'=>$status==='sent'?now():null,'failure_reason'=>$failure,'updated_at'=>now()]);
        });
        return true;
    }

    /**
     * True only when the provider certainly did not accept the message, so sending again cannot duplicate it:
     * the connection was never established, or the provider answered 429/5xx. A timeout after the request was
     * sent, a 4xx answer or a configuration error is not retried automatically.
     */
    /** A failure that happened after the request may have reached the provider: not a refusal and not missing configuration. */
    public static function outcomeUnknown(Throwable $e): bool
    {
        if ($e instanceof ProviderRejected || self::notAccepted($e)) {
            return false;
        }
        $text = strtolower($e->getMessage());
        return !str_contains($text, 'not configured') && !str_contains($text, 'unsupported message channel');
    }

    public static function notAccepted(Throwable $e): bool
    {
        if ($e instanceof ProviderRejected) {
            return $e->status === 429 || $e->status >= 500;
        }
        $text = strtolower($e->getMessage());
        foreach (['curl error 6:', 'curl error 7:', 'could not resolve host', 'connection refused', 'failed to connect', 'connection could not be established'] as $needle) {
            if (str_contains($text, $needle)) {
                return true;
            }
        }
        return false;
    }

    /** Messages a dead worker left "processing": their outcome is unknown, so they are failed for a person to check. */
    public function recoverStale(int $minutes): int
    {
        $this->access->assertTransactional(['notif_messages']);
        return DB::table('notif_messages')->where('status','processing')->where('updated_at','<',now()->subMinutes(max(1,$minutes)))
            ->update(['status'=>'failed','updated_at'=>now(),
                'failure_reason'=>'Sending was interrupted; delivery is unknown. Check the provider log for this recipient before resending.']);
    }
}
