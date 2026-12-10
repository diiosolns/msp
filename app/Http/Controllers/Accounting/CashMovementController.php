<?php
namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Services\Accounting\{CashMovementService,BankingAccess,BankingDateFilter};
use App\Models\Accounting\AccCashboxe;
use Illuminate\Http\Request;

class CashMovementController extends Controller
{
    public function __construct(private readonly CashMovementService $service,private readonly BankingAccess $access) {}
    public function index(Request $request)
    {
        $records=$this->service->query($request)->latest('id')->paginate($this->access->pageSize())->withQueryString();
        $branches=$this->access->branches();$dates=BankingDateFilter::resolve($request);
        $cashboxes=$this->access->scope(AccCashboxe::query())->orderBy('name')->get(['id','name','code']);
        return view('accounting.cash-movements.index',compact('records','branches','cashboxes','dates'));
    }
    public function show(int $cash_movement)
    {
        $record=$this->service->find($cash_movement);
        return view('accounting.cash-movements.show',compact('record'));
    }
}
