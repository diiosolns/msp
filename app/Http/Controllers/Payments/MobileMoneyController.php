<?php
namespace App\Http\Controllers\Payments;
use App\Http\Controllers\Controller;
use App\Models\Payments\PayTransaction;
use App\Services\Payments\PaymentsAccess;
use Illuminate\Http\Request;
final class MobileMoneyController extends Controller
{
    public function __construct(private readonly PaymentsAccess $a) {}
    public function index(Request $r){ $this->a->view('payments.mobile_money.view');$f=$this->a->filters($r);
        $q=$this->a->transactions(PayTransaction::query())->whereHas('method',fn($m)=>$m->where('method_type','mobile_money'));
        if($s=$f['q']??null)$q->where(fn($x)=>$x->where('transaction_number','like',"%$s%")->orWhere('provider_reference','like',"%$s%"));
        if($s=$f['status']??null)$q->where('status',$s);$this->a->dates($q,$f,'initiated_at');
        return view('payments.transactions.index',['records'=>$q->latest('initiated_at')->paginate($this->a->size($f))->withQueryString(),'summary'=>collect(),'branches'=>collect()]); }
    public function show(int $payment){ $this->a->view('payments.mobile_money.view');$record=$this->a->transactions(PayTransaction::query())->whereHas('method',fn($m)=>$m->where('method_type','mobile_money'))->with(['method','branch','client','payRefunds','payReconciliationLines'])->findOrFail($payment);
        return view('payments.transactions.show',['record'=>$record]); }
}
