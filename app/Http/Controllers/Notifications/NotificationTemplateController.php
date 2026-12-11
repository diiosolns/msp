<?php
namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Services\Notifications\NotificationTemplateService;
use App\Services\Notifications\NotificationAccess;
use Illuminate\Http\Request;

final class NotificationTemplateController extends Controller
{
    public function __construct(private readonly NotificationTemplateService $service) {}
    public function index(Request $request) { $this->service->view(); return view('notifications.templates.index',$this->service->list($request)); }
    public function show($template) { $this->service->view(); return view('notifications.templates.show',['template'=>$this->service->find(NotificationAccess::id($template))]); }
    public function create() { $this->service->manage(false); return view('notifications.templates.form',['template'=>null]); }
    public function store(Request $request) { $id=$this->service->save($this->service->validate($request)); return redirect()->route('notifications.templates.show',$id)->with('success','Template created.'); }
    public function edit($template) { $this->service->manage(true); return view('notifications.templates.form',['template'=>$this->service->find(NotificationAccess::id($template))]); }
    public function update(Request $request,$template) { $id=NotificationAccess::id($template); $this->service->find($id); $this->service->save($this->service->validate($request,$id),$id); return redirect()->route('notifications.templates.show',$id)->with('success','Template updated.'); }
}
