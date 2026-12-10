@extends('layouts.tenant')
@section('title','Payment refund')
@section('content')
<div class="container-xl py-3">
@include('payments.partials.alerts')
<div class="page-header mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">Payment refund #{{ $record->id }}</h2><p class="text-secondary mb-0">View the recorded details and current processing status.</p></div><div class="col-auto ms-auto d-flex gap-2"><a class="btn btn-outline-secondary" href="{{ route('payments.refunds.index') }}">Back to register</a>@if(($canApprove ?? false) && $record->status==='pending' && (int)$record->requested_by!==(int)auth()->id())
 <form method="POST" action="{{ route('payments.refunds.decide',$record->id) }}" class="d-inline">@csrf<input type="hidden" name="decision" value="approve"><button class="btn btn-success" onclick="return confirm('Approve this refund request?')">Approve</button></form>
 <form method="POST" action="{{ route('payments.refunds.decide',$record->id) }}" class="d-inline">@csrf<input type="hidden" name="decision" value="reject"><button class="btn btn-outline-danger" onclick="return confirm('Reject this refund request?')">Reject</button></form>@endif</div></div></div>
@include('payments.partials.detail',['heading'=>'Payment refund details','fields'=>['Refund reference'=>$record->refund_reference,'Payment transaction ID'=>$record->payment_transaction_id,'Amount'=>$record->amount,'Reason'=>$record->reason,'Status'=>$record->status,'Requested by'=>$record->requested_by,'Approved by'=>$record->approved_by,'Processed at'=>$record->processed_at,'Created at'=>$record->created_at]])

</div>
@endsection
