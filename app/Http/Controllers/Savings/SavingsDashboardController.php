<?php
namespace App\Http\Controllers\Savings;

use App\Http\Controllers\Controller;
use App\Services\Savings\SavingsAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SavingsDashboardController extends Controller
{
    public function __construct(private readonly SavingsAccess $scope) {}
    public function index(Request $request)
    {
        $this->scope->authorize('savings.dashboard.view');
        $f=$request->validate(['date_from'=>['nullable','date_format:Y-m-d'],
            'date_to'=>['nullable','date_format:Y-m-d','after_or_equal:date_from']]);
        $accounts=$this->scope->accounts();
        $tx=DB::table('savings_transactions as t')->join('savings_accounts as a', function ($j) {
            $j->on('a.id','=','t.savings_account_id')->on('a.tenant_id','=','t.tenant_id');
        })->where('t.tenant_id',$this->scope->tenantId())->whereIn('a.branch_id',$this->scope->branchIds())->where('t.status','posted');
        if (!empty($f['date_from'])) $tx->whereDate('t.value_date','>=',$f['date_from']);
        if (!empty($f['date_to'])) $tx->whereDate('t.value_date','<=',$f['date_to']);
        $flow=(clone $tx)->selectRaw("transaction_type, COUNT(*) as transaction_count, SUM(amount) as total_amount")
            ->groupBy('transaction_type')->get();
        return view('savings.dashboard.index', ['accountCount'=>(clone $accounts)->count(),
            'ledgerTotal'=>(clone $accounts)->sum('ledger_balance'),
            'availableTotal'=>(clone $accounts)->sum('available_balance'),
            'interestTotal'=>(clone $accounts)->sum('accrued_interest'), 'flow'=>$flow]);
    }
}
