@extends('layouts.tenant')
@section('title','Payment method')
@section('content')
<div class="container-xl py-3">
@include('payments.partials.alerts')
<div class="page-header mb-3"><div class="row align-items-center"><div class="col"><h2 class="page-title">Payment method #{{ $record->id }}</h2><p class="text-secondary mb-0">View the recorded details and current processing status.</p></div><div class="col-auto ms-auto d-flex gap-2"><a class="btn btn-outline-secondary" href="{{ route('payments.methods.index') }}">Back to register</a>@if($canWrite ?? false)<a class="btn btn-primary" href="{{ route('payments.methods.edit',$record->id) }}">Edit method</a>@endif</div></div></div>
@include('payments.partials.detail',['heading'=>'Payment method details','fields'=>['Code'=>$record->code,'Name'=>$record->name,'Type'=>$record->method_type,'Enabled'=>$record->enabled,'Transactions'=>$record->pay_transactions_count,'Created'=>$record->created_at]])

</div>
@endsection
