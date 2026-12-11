<?php
namespace App\Http\Controllers\Payments;
use App\Http\Controllers\Controller;
use App\Models\Payments\PayReconciliation;
use App\Services\Payments\{PaymentsAccess,PaymentReconciliationService};
use Illuminate\Http\Request;
final class PaymentReconciliationController extends Controller
{
    public function __construct(private readonly PaymentsAccess $a,private readonly PaymentReconciliationService $service) {}
    public function index(Request $r){$this->a->view('payments.reconciliations.view');$f=$this->a->filters($r);$q=PayReconciliation::where('tenant_id',$this->a->tenant())->withCount('payReconciliationLines');
        if($s=$f['provider']??null)$q->where('provider',$s);if($s=$f['status']??null)$q->where('status',$s);
        if($s=$f['q']??null)$q->where('provider','like',"%$s%");$this->a->dates($q,$f,'reconciliation_date');
        return view('payments.reconciliations.index',['records'=>$q->orderByDesc('reconciliation_date')->paginate($this->a->size($f))->withQueryString(),
            'canWrite'=>$this->a->access->canManage('payments.reconciliations.create')]);}
    public function show(int $reconciliation){$this->a->view('payments.reconciliations.view');$record=PayReconciliation::where('tenant_id',$this->a->tenant())->with(['preparedBy','approvedBy'])->findOrFail($reconciliation);
        $lines=$record->payReconciliationLines()->where('tenant_id',$this->a->tenant())->where(fn($q)=>$q->whereNull('payment_transaction_id')->orWhereIn('payment_transaction_id',$this->a->visiblePaymentsSubquery()))->orderBy('id')->paginate(50);
        return view('payments.reconciliations.show',['record'=>$record,'lines'=>$lines,'canApprove'=>$this->a->access->canManage('payments.reconciliations.approve')]);}
    public function create(){ $this->a->write('payments.reconciliations.create');return view('payments.reconciliations.create'); }
    public function store(Request $r){$this->a->write('payments.reconciliations.create');$data=$r->validate(['provider'=>'required|string|max:100','reconciliation_date'=>'required|date',
        'statement_lines'=>'required|string|max:150000']);
        $lines=[];foreach(preg_split('/\r\n|\r|\n/',trim($data['statement_lines'])) as $i=>$line){
            $parts=str_getcsv($line);if(count($parts)!==2)throw \Illuminate\Validation\ValidationException::withMessages(['statement_lines'=>'Line '.($i+1).' must contain provider reference and amount separated by a comma.']);
            $lines[]=['provider_reference'=>trim($parts[0]),'provider_amount'=>trim($parts[1])];
        }
        if(count($lines)>1000)throw \Illuminate\Validation\ValidationException::withMessages(['statement_lines'=>'Maximum 1,000 lines per reconciliation.']);
        $record=$this->service->prepare($data,$lines);return redirect()->route('payments.reconciliations.show',$record->id)->with('success','Statement matched and saved for independent review.');}
    public function approve(int $reconciliation){$this->a->approve('payments.reconciliations.approve');$record=PayReconciliation::where('tenant_id',$this->a->tenant())->findOrFail($reconciliation);
        $this->service->approve($record);return back()->with('success','Reconciliation approved.');}
}
