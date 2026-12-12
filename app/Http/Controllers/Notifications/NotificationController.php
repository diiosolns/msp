<?php
namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Services\Notifications\{NotificationAccess,NotificationMessageService,NotificationTemplateService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class NotificationController extends Controller
{
    public function __construct(private readonly NotificationMessageService $service, private readonly NotificationTemplateService $templates, private readonly NotificationAccess $access) {}
    public function index(Request $request) { $this->service->view(null); return view('notifications.messages.index',$this->service->list($request)); }
    public function show($notification) {
        $this->service->view(null); $message=$this->service->find(NotificationAccess::id($notification));
        $logs=DB::table('notif_delivery_logs')->where('tenant_id',$this->access->tenantId())->where('message_id',$message->id)->orderByDesc('id')->get();
        return view('notifications.messages.show',compact('message','logs'));
    }
    public function create() { $this->service->manage(null); return view('notifications.messages.form',['channel'=>null,'templates'=>$this->templates->options()]); }
    public function store(Request $request) { $id=$this->service->create($this->service->validate($request)); return redirect()->route('notifications.show',$id)->with('success','Notification queued.'); }
    public function cancel($notification) { $this->service->cancel(NotificationAccess::id($notification)); return back()->with('success','Notification cancelled.'); }
    public function retry(Request $request, $notification) { $this->service->retry(NotificationAccess::id($notification), $request->only(['confirm_unknown','resend_reason'])); return back()->with('success','Notification queued for retry.'); }
}
