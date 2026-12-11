<?php
namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Services\Notifications\{NotificationMessageService,NotificationTemplateService};
use Illuminate\Http\Request;

final class SmsController extends Controller
{
    public function __construct(private readonly NotificationMessageService $service, private readonly NotificationTemplateService $templates) {}
    public function index(Request $request) { $this->service->view('sms'); return view('notifications.messages.index',$this->service->list($request,'sms')); }
    public function create() { $this->service->manage('sms'); return view('notifications.messages.form',['channel'=>'sms','templates'=>$this->templates->options('sms')]); }
    public function store(Request $request) { $id=$this->service->create($this->service->validate($request,'sms')); return redirect()->route('notifications.show',$id)->with('success','SMS queued.'); }
}
