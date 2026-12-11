@extends('layouts.tenant')
@section('title',$spec['title'].' #'.$record->id)
@section('content')
<div class="container-xl py-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div><div class="text-secondary">{{ $spec['title'] }} / #{{ $record->id }}</div><h2 class="page-title">Record details</h2></div>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-secondary" href="{{ route($spec['route'].'.index') }}"><i class="ti ti-arrow-left me-1"></i> Back</a>
            @if(!empty($spec['write']) && $spec['route']!=='accounting.journals' && app(\App\Support\TenantAccess::class)->canManage(\App\Services\Accounting\BankingAccess::code($spec['route'],'update')))
                <a class="btn btn-primary" href="{{ route($spec['route'].'.edit',$record->id) }}">Edit</a>
            @endif
            @if(($record->status ?? null)==='draft' && (int)($record->requested_by ?? 0)!==(int)auth()->id() && app(\App\Support\TenantAccess::class)->canManage('accounting.expenses.approve',(int)$record->branch_id))
                <form method="POST" action="{{ route('accounting.expenses.approve',$record->id) }}">@csrf<button class="btn btn-success">Approve expense</button></form>
            @endif
            @if(($record->status ?? null)==='approved' && app(\App\Support\TenantAccess::class)->canManage('payments.settlements.create',(int)$record->branch_id))
                <a class="btn btn-primary" href="{{ route('payments.settlements.create',['source_type'=>'expense_payment','source_id'=>$record->id]) }}">Pay through settlement</a>
            @endif
        </div>
    </div>
    @include('accounting.partials.banking-alerts')
    <div class="card"><div class="card-header"><h3 class="card-title">{{ $spec['title'] }} information</h3></div>
        <div class="card-body"><div class="row g-3">
            @foreach((array)$record as $field=>$value)
                @if(!in_array($field,['tenant_id','configuration'],true))
                    <div class="col-md-6 col-lg-4">
                        <div class="text-secondary small">{{ ucwords(str_replace('_',' ',$field)) }}</div>
                        <div class="fw-medium text-break">
                            @if(in_array($field,['amount','tax_amount','total_debit','total_credit','opening_debit','opening_credit','period_debit','period_credit','closing_debit','closing_credit','exchange_rate'],true))
                                {{ $value ?? '—' }}{{-- exact decimal string; never cast money through float --}}
                            @else {{ is_scalar($value)?($value===''?'—':($value??'—')):'—' }} @endif
                        </div>
                    </div>
                @endif
            @endforeach
        </div></div>
    </div>
</div>
@endsection
