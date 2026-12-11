<?php
namespace App\Http\Controllers\Payments;
use App\Http\Controllers\Controller;
use App\Models\Payments\PayTransaction;
use App\Services\Payments\PaymentsAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class PaymentTransactionController extends Controller
{
    public function __construct(private readonly PaymentsAccess $a) {}
    public function index(Request $r){
        $this->a->view('payments.view');$f=$this->a->filters($r);$q=$this->a->transactions(PayTransaction::query())->with(['method','branch']);
        if($s=$f['q']??null)$q->where(fn($x)=>$x->where('transaction_number','like',"%$s%")->orWhere('provider_reference','like',"%$s%")->orWhere('uuid','like',"%$s%"));
        foreach(['status','provider','direction','branch_id'] as $k)if($v=$f[$k]??null)$q->where($k,$v);
        $this->a->dates($q,$f,'initiated_at');
        $summary=(clone $q)->selectRaw('currency_code, direction, COUNT(*) AS total_count, SUM(amount) AS total_amount')->groupBy('currency_code','direction')->get();
        return view('payments.transactions.index',['records'=>$q->latest('initiated_at')->paginate($this->a->size($f))->withQueryString(),
            'summary'=>$summary,'branches'=>DB::table('branch_offices')->where('tenant_id',$this->a->tenant())->whereIn('id',$this->a->branchIds())->orderBy('name')->get(['id','name'])]);
    }
    public function show(int $payment){$this->a->view('payments.view');$record=$this->a->transactions(PayTransaction::query())->with(['method','branch','client','payRefunds','payReconciliationLines'])->findOrFail($payment);
        return view('payments.transactions.show',['record'=>$record]);}
}
