@extends('layouts.tenant')
@section('title','Create savings product')
@section('content')
<div class="container-xl py-3"><h2 class="page-title mb-3">Create savings product</h2>@include('savings._alerts')
<form method="POST" action="{{ route('savings.products.store') }}" class="card"><div class="card-body">@include('savings.products._form')</div></form></div>
@endsection
