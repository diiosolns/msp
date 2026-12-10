@extends('layouts.tenant')
@section('title','Edit savings product')
@section('content')
<div class="container-xl py-3"><h2 class="page-title mb-3">Edit savings product</h2>@include('savings._alerts')
<form method="POST" action="{{ route('savings.products.update',$record->id) }}" class="card"><div class="card-body">@include('savings.products._form')</div></form></div>
@endsection
