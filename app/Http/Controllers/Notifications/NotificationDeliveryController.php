<?php
namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Services\Notifications\{NotificationAccess,NotificationDeliveryService};
use Illuminate\Http\Request;

final class NotificationDeliveryController extends Controller
{
    public function __construct(private readonly NotificationDeliveryService $service) {}
    public function index(Request $request) { $this->service->view(); return view('notifications.delivery.index',$this->service->list($request)+['providerOptions'=>\App\Support\FormOptions::presentProviders('notif_delivery_logs',(int)app(\App\Support\TenantAccess::class)->id())]); }
    public function show($delivery) { $this->service->view(); return view('notifications.delivery.show',['log'=>$this->service->find(NotificationAccess::id($delivery))]); }
}
