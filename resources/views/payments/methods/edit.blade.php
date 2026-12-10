@extends('layouts.tenant')
@section('title','Edit payment method')
@section('content')
<div class="container-xl py-3"><div class="page-header mb-3"><h2 class="page-title">Edit payment method</h2></div>
@include('payments.partials.alerts')
<form method="POST" action="{{ route('payments.methods.update',$record->id) }}">@csrf
@method('PUT')
@include('payments.methods._form')
</form></div>
@endsection
