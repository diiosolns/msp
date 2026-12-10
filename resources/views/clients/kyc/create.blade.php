@extends('layouts.tenant')
@section('title', 'New KYC Review')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row g-2 align-items-center"><div class="col"><div class="page-pretitle">Clients / KYC Reviews</div><h2 class="page-title">New KYC Review</h2><div class="text-secondary mt-1">Document an identity verification and risk assessment decision.</div></div><div class="col-auto ms-auto"><a href="{{ route('clients.kyc.index') }}" class="btn btn-outline-secondary">Back to Reviews</a></div></div></div></div>
<div class="page-body"><div class="container-xl"><div class="row justify-content-center"><div class="col-xl-10">
    @if($errors->any())<div class="alert alert-danger"><strong>Please correct these errors:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ route('clients.kyc.store') }}">@csrf @include('clients.kyc._form')</form>
</div></div></div></div>
@endsection
