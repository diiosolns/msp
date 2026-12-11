<?php
namespace App\Services\Accounting;

use App\Models\Accounting\AccCashMovement;
use Illuminate\Http\Request;

final class CashMovementService
{
    public function __construct(private readonly BankingAccess $access) {}
    public function query(Request $request)
    {
        $this->access->view('accounting.cash_movements.view');
        $q=$this->access->scope(AccCashMovement::query())->with(['cashbox:id,code,name','branch:id,name','journalEntry:id,journal_number,status']);
        if($request->filled('q')){ $term=trim((string)$request->query('q'));
            $q->where(fn($x)=>$x->where('reference','like',"%{$term}%")
                ->orWhereHas('cashbox',fn($c)=>$c->where('name','like',"%{$term}%")->orWhere('code','like',"%{$term}%"))); }
        if($request->filled('status')) $q->where('status',$request->query('status'));
        if($request->filled('movement_type')) $q->where('movement_type',$request->query('movement_type'));
        if($request->filled('branch_id')) $q->where('branch_id',(int)$request->query('branch_id'));
        if($request->filled('cashbox_id')) $q->where('cashbox_id',(int)$request->query('cashbox_id'));
        return BankingDateFilter::apply($q,'created_at',BankingDateFilter::resolve($request));
    }
    public function find(int $id): AccCashMovement
    { $this->access->view('accounting.cash_movements.view');return $this->access->scope(AccCashMovement::query())
        ->with(['cashbox','branch','journalEntry','initiatedBy','approvedBy'])->findOrFail($id); }
}
