@extends('layouts.tenant')
@section('title', 'Register Collateral')
@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / Clients / Collaterals</div>
                <h2 class="page-title">Register Collateral</h2>
                <div class="text-secondary mt-1">Record an asset pledged by a client.</div>
            </div>
            <div class="col-auto ms-auto"><a href="{{ route('clients.collaterals.index') }}" class="btn btn-outline-secondary">Back to Collaterals</a></div>
        </div>
    </div>
</div>
<div class="page-body"><div class="container-xl"><div class="row justify-content-center"><div class="col-xl-10">
    @if($errors->any())
        <div class="alert alert-danger"><strong>Please correct the following errors:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <form method="POST" action="{{ route('clients.collaterals.store') }}" enctype="multipart/form-data">
        @csrf
        @include('clients.collaterals._form')
    </form>
</div></div></div></div>
@endsection
