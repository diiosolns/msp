<?php
namespace App\Http\Controllers\Payments;
use App\Http\Controllers\Controller;
use App\Models\Payments\{PayTransaction,PayRefund,PayReconciliation,PayWebhookEvent};
use App\Services\Payments\PaymentsAccess;
use Illuminate\Http\Request;
final class PaymentDashboardController extends Controller
{
    public function __construct(private readonly PaymentsAccess $a) {}
    public function index(Request $r){$this->a->view('payments.view');$f=$this->a->filters($r);
        $q=$this->a->transactions(PayTransaction::query());$this->a->dates($q,$f,'initiated_at');
        $totals=(clone $q)->selectRaw('currency_code, direction, status, COUNT(*) as transaction_count, SUM(amount) as amount_total')->groupBy('currency_code','direction','status')->get();
        $recent=(clone $q)->latest('initiated_at')->limit(12)->get();
        $refunds=PayRefund::where('tenant_id',$this->a->tenant())->whereIn('payment_transaction_id',$this->a->visiblePaymentsSubquery())->where('status','pending')->count();
        $reconciliations=PayReconciliation::where('tenant_id',$this->a->tenant())->where('status','pending_review')->count();
        $webhooks=PayWebhookEvent::where('tenant_id',$this->a->tenant())->where('processing_status','failed')->count();
        return view('payments.dashboard.index',compact('totals','recent','refunds','reconciliations','webhooks'));}
}
