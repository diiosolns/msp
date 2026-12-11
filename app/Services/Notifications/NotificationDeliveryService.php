<?php
namespace App\Services\Notifications;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class NotificationDeliveryService
{
    public function __construct(private readonly NotificationAccess $access) {}
    public function view(): void { $this->access->view('notifications.delivery.view'); }
    public function find(int $id): object
    {
        return DB::table('notif_delivery_logs as l')->join('notif_messages as m',function($j){$j->on('m.id','=','l.message_id')->on('m.tenant_id','=','l.tenant_id');})
            ->where('l.tenant_id',$this->access->tenantId())->where('l.id',$id)
            ->select('l.*','m.channel','m.recipient','m.subject','m.status as message_status')->first()??abort(404);
    }
    public function list(Request $request): array
    {
        $filters=$request->validate(['q'=>'nullable|string|max:120','status'=>'nullable|in:sent,failed,delivered','provider'=>'nullable|string|max:100','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d','per_page'=>'nullable|in:10,25,50,100']);
        $q=DB::table('notif_delivery_logs as l')->join('notif_messages as m',function($j){$j->on('m.id','=','l.message_id')->on('m.tenant_id','=','l.tenant_id');})
            ->where('l.tenant_id',$this->access->tenantId())->select('l.*','m.channel','m.recipient');
        if (!empty($filters['q'])) $q->where(fn($x)=>$x->where('m.recipient','like','%'.$filters['q'].'%')->orWhere('l.provider_message_id','like','%'.$filters['q'].'%'));
        if (!empty($filters['status'])) $q->where('l.status',$filters['status']);
        if (!empty($filters['provider'])) $q->where('l.provider',$filters['provider']);
        if (!empty($filters['from'])) $q->whereDate('l.created_at','>=',$filters['from']);
        if (!empty($filters['to'])) $q->whereDate('l.created_at','<=',$filters['to']);
        return ['logs'=>$q->orderByDesc('l.id')->paginate((int)($filters['per_page']??25))->withQueryString(),'filters'=>$filters];
    }
}
