@extends('layouts.tenant')
@section('title', 'Edit Loan Product')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center"><div class="col"><div class="page-pretitle">Microfinance Management / Loans / Products</div><h2 class="page-title">Edit Loan Product</h2><div class="text-secondary mt-1">{{ $record->code }} · {{ $record->name }}</div></div><div class="col-auto ms-auto"><a href="{{ route('loans.products.show', $record->id) }}" class="btn btn-outline-secondary">Back to Product</a></div></div></div></div>
<div class="page-body"><div class="container-xl"><div class="row justify-content-center"><div class="col-xl-11">
    @if($errors->any())<div class="alert alert-danger"><strong>Please correct the following errors:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ route('loans.products.update', $record->id) }}">@csrf @method('PUT') @include('loans.products._form')</form>
</div></div></div></div>
@endsection
