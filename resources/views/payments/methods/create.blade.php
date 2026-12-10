@extends('layouts.tenant')
@section('title','New payment method')
@section('content')
<div class="container-xl py-3"><div class="page-header mb-3"><h2 class="page-title">Create payment method</h2></div>
@include('payments.partials.alerts')
<form method="POST" action="{{ route('payments.methods.store') }}">@csrf

@include('payments.methods._form')
</form></div>
@endsection
