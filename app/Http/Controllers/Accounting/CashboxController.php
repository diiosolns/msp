<?php
namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Services\Accounting\{CashboxService,BankingAccess,BankingDateFilter};
use Illuminate\Http\Request;

class CashboxController extends Controller
{
    public function __construct(private readonly CashboxService $service,private readonly BankingAccess $access) {}
    public function index(Request $request)
    {
        $records=$this->service->query($request)->latest('id')->paginate($this->access->pageSize())->withQueryString();
        $branches=$this->access->branches();$dates=BankingDateFilter::resolve($request);
        return view('accounting.cashboxes.index',compact('records','branches','dates'));
    }
    public function show(int $cashbox)
    {
        $record=$this->service->find($cashbox);
        $movements=$record->accCashMovements()->where('tenant_id',$this->access->tenantId())
            ->latest('id')->paginate(10)->withQueryString();
        return view('accounting.cashboxes.show',compact('record','movements'));
    }
    public function create()
    {
        $options=$this->service->options();
        return view('accounting.cashboxes.form',array_merge($options,['record'=>null]));
    }
    public function store(Request $request)
    {
        $record=$this->service->create($request);
        return redirect()->route('accounting.cashboxes.show',$record->id)->with('success','Cashbox created successfully.');
    }
    public function edit(int $cashbox)
    {
        $record=$this->service->find($cashbox);$options=$this->service->options();
        return view('accounting.cashboxes.form',array_merge($options,compact('record')));
    }
    public function update(Request $request,int $cashbox)
    {
        $record=$this->service->update($request,$cashbox);
        return redirect()->route('accounting.cashboxes.show',$record->id)->with('success','Cashbox updated successfully.');
    }
}
