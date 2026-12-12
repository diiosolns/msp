@extends('layouts.tenant')
@section('title', 'Allocation #'.$record->id)
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center g-2"><div class="col"><div class="page-pretitle">Loans / Repayment Allocations</div><h2 class="page-title">Allocation #{{ $record->id }}</h2></div><div class="col-auto ms-auto"><a class="btn btn-outline-secondary" href="{{ route('loans.allocations.index') }}">Back to Register</a></div></div></div></div>
<div class="page-body"><div class="container-xl"><div class="card"><div class="card-header"><h3 class="card-title">Allocation Details</h3></div><div class="card-body"><div class="row g-3">
    @foreach(['Receipt'=>$record->repayment?->receipt_number,'Loan'=>$record->repayment?->loan?->loan_number,'Component'=>ucfirst($record->component),'Allocation Order'=>$record->allocation_order,'Amount'=>($record->repayment?->currency_code ?? '').' '.\App\Support\Ui\Money::text($record->amount, 4),'Installment Number'=>$record->schedule?->installment_number,'Installment Due Date'=>$record->schedule?->due_date?->format('d M Y'),'Repayment Status'=>$record->repayment?->status,'Created At'=>$record->created_at?->format('d M Y H:i')] as $label=>$value)
        <div class="col-md-4"><div class="text-secondary small">{{ $label }}</div><div class="fw-medium">{{ $value ?: '—' }}</div></div>
    @endforeach
</div></div><div class="card-footer d-flex gap-2"><a class="btn btn-primary" href="{{ route('loans.repayments.show',$record->repayment_id) }}">View Repayment</a>@if($record->schedule_id && Route::has('loans.schedules.show'))<a class="btn btn-outline-primary" href="{{ route('loans.schedules.show',$record->schedule_id) }}">View Installment</a>@endif</div></div></div></div>
@endsection
