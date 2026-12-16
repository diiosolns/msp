<?php
namespace App\Http\Controllers\Payments;
use App\Http\Controllers\Controller;
use App\Models\Payments\PayWebhookEvent;
use App\Services\Payments\PaymentsAccess;
use Illuminate\Http\Request;
final class PaymentWebhookController extends Controller
{
    public function __construct(private readonly PaymentsAccess $a) {}
    public function index(Request $r){$this->a->view('payments.webhooks.view');$f=$this->a->filters($r);$q=PayWebhookEvent::where('tenant_id',$this->a->tenant());
        if($s=$f['q']??null)$q->where(fn($x)=>$x->where('provider_event_id','like',"%$s%")->orWhere('event_type','like',"%$s%"));
        if($s=$f['provider']??null)$q->where('provider',$s);if($s=$f['status']??null)$q->where('processing_status',$s);
        $this->a->dates($q,$f,'received_at');return view('payments.webhooks.index',['records'=>$q->latest('received_at')->paginate($this->a->size($f))->withQueryString(),
            'providerOptions'=>\App\Support\FormOptions::presentProviders((new PayWebhookEvent)->getTable(),(int)$this->a->tenant())]);}
    public function show(int $webhook){$this->a->view('payments.webhooks.view');$record=PayWebhookEvent::where('tenant_id',$this->a->tenant())->findOrFail($webhook);
        return view('payments.webhooks.show',['record'=>$record]);}
}
