<?php
namespace App\Http\Controllers\Payments;
use App\Http\Controllers\Controller;
use App\Models\Payments\PayMethod;
use App\Services\Payments\{PaymentsAccess,PaymentMethodService};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
final class PaymentMethodController extends Controller
{
    public function __construct(private readonly PaymentsAccess $a,private readonly PaymentMethodService $service) {}
    public function index(Request $r) {
        $this->a->view('payments.methods.view');$f=$this->a->filters($r);$q=PayMethod::where('tenant_id',$this->a->tenant())->withCount('payTransactions');
        if($s=$f['q']??null)$q->where(fn($x)=>$x->where('code','like',"%$s%")->orWhere('name','like',"%$s%"));
        if($s=$f['method_type']??null)$q->where('method_type',$s);
        if(isset($f['status'])&&$f['status']!=='')$q->where('enabled',$f['status']==='enabled');
        $this->a->dates($q,$f,'created_at');
        return view('payments.methods.index',['records'=>$q->orderBy('name')->paginate($this->a->size($f))->withQueryString(),'canWrite'=>$this->a->access->canManage('payments.methods.create')]);
    }
    public function show(int $method){$this->a->view('payments.methods.view');return view('payments.methods.show',['record'=>PayMethod::where('tenant_id',$this->a->tenant())->withCount('payTransactions')->findOrFail($method),'canWrite'=>$this->a->access->canManage('payments.methods.update')]);}
    public function create(){ $this->a->write('payments.methods.create');return view('payments.methods.create'); }
    public function store(Request $r){$this->a->write('payments.methods.create');$data=$this->validated($r);$record=$this->service->create($data);return redirect()->route('payments.methods.show',$record->id)->with('success','Payment method created.');}
    public function edit(int $method){$this->a->write('payments.methods.update');return view('payments.methods.edit',['record'=>PayMethod::where('tenant_id',$this->a->tenant())->findOrFail($method)]);}
    public function update(Request $r,int $method){$this->a->write('payments.methods.update');$record=PayMethod::where('tenant_id',$this->a->tenant())->findOrFail($method);$this->service->update($record,$this->validated($r));return redirect()->route('payments.methods.show',$record->id)->with('success','Payment method updated.');}
    private function validated(Request $r):array{\App\Services\Tenancy\ReferenceNumberGenerator::acceptSuggestion($r,'code');return $r->validate(['code'=>['nullable','string','max:60','regex:/^[A-Za-z0-9_-]+$/'],'name'=>'required|string|max:150',
        'method_type'=>'required|string|in:cash,mobile_money,bank_transfer,card,other','enabled'=>'nullable|boolean']);}
}
