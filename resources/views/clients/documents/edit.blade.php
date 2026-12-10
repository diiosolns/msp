@extends('layouts.tenant')
@section('title', 'Edit Client Document')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center">
    <div class="col"><div class="page-pretitle">Clients / Documents</div><h2 class="page-title">Edit Document #{{ $record->id }}</h2><div class="text-secondary mt-1">Update document details or replace the file.</div></div>
    <div class="col-auto ms-auto"><a href="{{ route('clients.documents.show', $record->id) }}" class="btn btn-outline-secondary">Back to Document</a></div>
</div></div></div>
<div class="page-body"><div class="container-xl">
    @if($errors->any())<div class="alert alert-danger"><strong>Please correct the highlighted fields.</strong><ul class="mb-0 mt-2">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ route('clients.documents.update', $record->id) }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        @include('clients.documents._form')
    </form>
</div></div>
<link href="{{ asset('assets/libs/tom-select/dist/css/tom-select.bootstrap5.min.css') }}" rel="stylesheet"><script src="{{ asset('assets/libs/tom-select/dist/js/tom-select.complete.min.js') }}"></script><script>document.addEventListener('DOMContentLoaded',()=>{if(!window.TomSelect)return;document.querySelectorAll('select.js-document-select').forEach(el=>{if(!el.tomselect)new TomSelect(el,{create:false,allowEmptyOption:true});});});</script>
@endsection
