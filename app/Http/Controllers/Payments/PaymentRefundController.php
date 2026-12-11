<?php
namespace App\Http\Controllers\Payments;
use App\Http\Controllers\Controller;
use App\Models\Payments\{PayRefund,PayTransaction};
use App\Services\Payments\{PaymentsAccess,PaymentRefundService};
use Illuminate\Http\Request;
final class PaymentRefundController extends Controller
{
    public function __construct(private readonly PaymentsAccess $a,private readonly PaymentRefundService $service) {}
    private function scope(){return PayRefund::where('tenant_id',$this->a->tenant())->whereIn('payment_transaction_id',$this->a->visiblePaymentsSubquery());}
    public function index(Request $r){$this->a->view('payments.refunds.view');$f=$this->a->filters($r);$q=$this->scope()->with('paymentTransaction');
        if($s=$f['q']??null)$q->where(fn($x)=>$x->where('refund_reference','like',"%$s%")->orWhereHas('paymentTransaction',fn($p)=>$p->where('transaction_number','like',"%$s%")));
        if($s=$f['status']??null)$q->where('status',$s);$this->a->dates($q,$f,'created_at');
        return view('payments.refunds.index',['records'=>$q->latest('id')->paginate($this->a->size($f))->withQueryString(),
            'canWrite'=>$this->a->access->canManage('payments.refunds.create')]);}
    public function show(int $refund){$this->a->view('payments.refunds.view');return view('payments.refunds.show',['record'=>$this->scope()->with(['paymentTransaction','requestedBy','approvedBy'])->findOrFail($refund),
        'canApprove'=>$this->a->access->canManage('payments.refunds.decide')]);}
    public function create(Request $r){$this->a->write('payments.refunds.create');$payments=$this->a->transactions(PayTransaction::query())->where('status','completed')->latest('id')->limit(200)->get(['id','transaction_number','amount','currency_code']);
        return view('payments.refunds.create',['payments'=>$payments,'selected'=>(int)$r->query('payment_transaction_id',0)]);}
    public function store(Request $r){$this->a->write('payments.refunds.create');$data=$r->validate(['payment_transaction_id'=>'required|integer','amount'=>['required','regex:/^\d{1,14}(\.\d{1,4})?$/D'],'reason'=>'required|string|min:10|max:2000']);
        $record=$this->service->request($data);return redirect()->route('payments.refunds.show',$record->id)->with('success','Refund request submitted for approval.');}
    public function decide(Request $r,int $refund){$this->a->approve('payments.refunds.decide');$data=$r->validate(['decision'=>'required|in:approve,reject']);
        $record=$this->scope()->findOrFail($refund);$this->service->decide($record,$data['decision']==='approve');return back()->with('success','Refund decision recorded.');}
}
