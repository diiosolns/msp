@extends('layouts.tenant')
@section('title','Payment transaction')
@section('content')
<div class="container-xl py-3">
@include('payments.partials.alerts')
<div class="page-header mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">Payment transaction #{{ $record->id }}</h2><p class="text-secondary mb-0">View the recorded details and current processing status.</p></div><div class="col-auto ms-auto d-flex gap-2"><a class="btn btn-outline-secondary" href="{{ route('payments.index') }}">Back to register</a></div></div></div>
@include('payments.partials.detail',['heading'=>'Payment transaction details','fields'=>['Transaction number'=>$record->transaction_number,'UUID'=>$record->uuid,'Branch ID'=>$record->branch_id,'Provider'=>$record->provider,'Provider reference'=>$record->provider_reference,'Direction'=>$record->direction,'Purpose'=>$record->purpose,'Amount'=>$record->amount,'Fee'=>$record->fee_amount,'Currency'=>$record->currency_code,'Status'=>$record->status,'Initiated'=>$record->initiated_at,'Completed'=>$record->completed_at,'Failure reason'=>$record->failure_reason,'Idempotency key'=>$record->idempotency_key,'Source type'=>$record->source_type,'Source ID'=>$record->source_id]])
<div class="card mb-3"><div class="card-header"><h3 class="card-title">Related records</h3></div><div class="card-body"><div class="row g-3"><div class="col-md-6"><h4>Refunds</h4>@forelse($record->payRefunds as $refund)<div><a href="{{ route('payments.refunds.show',$refund->id) }}">{{ $refund->refund_reference }}</a> — {{ $refund->status }}</div>@empty<p class="text-secondary">No refunds.</p>@endforelse</div><div class="col-md-6"><h4>Reconciliation lines</h4>@forelse($record->payReconciliationLines as $line)<div>{{ $line->provider_reference }} — {{ $line->match_status }}</div>@empty<p class="text-secondary">Not yet reconciled.</p>@endforelse</div></div></div></div>
</div>
@endsection
