<?php
namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Optional trusted provider callback. Never put this endpoint behind auth/tenant middleware. */
final class NotificationWebhookController extends Controller
{
    public function sms(Request $request)
    {
        $secret=(string)config('communications.sms.webhook_secret','');
        abort_if($secret==='',503,'SMS webhook is not configured.');
        $received=(string)$request->header('X-Communications-Signature','');
        $expected=hash_hmac('sha256',$request->getContent(),$secret);
        abort_unless(preg_match('/^[a-f0-9]{64}$/i',$received) && hash_equals($expected,strtolower($received)),401);
        $data=$request->validate(['tenant_id'=>'required|integer|min:1','provider_message_id'=>'required|string|max:255','status'=>'required|in:delivered,failed']);
        $tenantId=(int)$data['tenant_id'];
        $log=DB::table('notif_delivery_logs')->where('tenant_id',$tenantId)->where('provider_message_id',$data['provider_message_id'])->orderByDesc('id')->first();
        abort_unless($log,404);
        DB::transaction(function() use($log,$tenantId,$data){
            $message=DB::table('notif_messages')->where('tenant_id',$tenantId)->where('id',$log->message_id)->lockForUpdate()->first();
            abort_unless($message && $message->channel==='sms',404);
            if (!in_array($message->status,['sent','delivered'],true)) return;
            if ($message->status==='delivered') return;
            DB::table('notif_delivery_logs')->where('id',$log->id)->where('tenant_id',$tenantId)->update([
                'status'=>$data['status'],'delivered_at'=>$data['status']==='delivered'?now():null,'updated_at'=>now()]);
            DB::table('notif_messages')->where('id',$message->id)->where('tenant_id',$tenantId)->update([
                'status'=>$data['status'],'failure_reason'=>$data['status']==='failed'?'SMS provider reported delivery failure.':null,'updated_at'=>now()]);
        });
        return response()->json(['ok'=>true]);
    }
}
