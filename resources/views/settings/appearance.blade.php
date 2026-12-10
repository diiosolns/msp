@extends('layouts.tenant')
@section('title','Appearance') @section('content')<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center"><div class="col"><div class="page-pretitle">Microfinance Management</div><h2 class="page-title">Appearance</h2></div><div class="col-auto ms-auto"><div class="btn-list"></div></div></div></div></div>
<div class="page-body"><div class="container-xl"><div class="row justify-content-center"><div class="col-xl-9">
<form method="POST" action="{{ $formAction ?? '#' }}" enctype="multipart/form-data">@csrf
@if(!empty($formMethod) && strtoupper($formMethod)!=='POST') @method($formMethod) @endif
<div class="card"><div class="card-header"><h3 class="card-title">Appearance</h3></div><div class="card-body"><div class="row g-3"><div class="col-md-6"><x-forms.input name="name" label="Name" type="text" :value="$record->name ?? null" /></div><div class="col-12"><x-forms.textarea name="description" label="Description" :value="$record->description ?? null" /></div></div></div>
<div class="card-footer text-end"><a href="#" class="btn btn-link">Cancel</a><button class="btn btn-primary" type="submit">Save</button></div></div>
</form></div></div></div></div>@endsection
