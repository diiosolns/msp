<?php
namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Services\Notifications\{NotificationMessageService,NotificationTemplateService};
use Illuminate\Http\Request;

final class EmailController extends Controller
{
    public function __construct(private readonly NotificationMessageService $service, private readonly NotificationTemplateService $templates) {}
    public function index(Request $request) { $this->service->view('email'); return view('notifications.messages.index',$this->service->list($request,'email')); }
    public function create() { $this->service->manage('email'); return view('notifications.messages.form',['channel'=>'email','templates'=>$this->templates->options('email')]); }
    public function store(Request $request) { $id=$this->service->create($this->service->validate($request,'email')); return redirect()->route('notifications.show',$id)->with('success','Email queued.'); }
}
