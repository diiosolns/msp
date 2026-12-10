@extends('layouts.tenant')
@section('title', 'Edit Collateral')
@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance Management / Clients / Collaterals</div>
                <h2 class="page-title">Edit Collateral #{{ $record->id }}</h2>
                <div class="text-secondary mt-1">Update the asset details and supporting document.</div>
            </div>
            <div class="col-auto ms-auto"><a href="{{ route('clients.collaterals.show', $record->id) }}" class="btn btn-outline-secondary">Back to Details</a></div>
        </div>
    </div>
</div>
<div class="page-body"><div class="container-xl"><div class="row justify-content-center"><div class="col-xl-10">
    @if($errors->any())
        <div class="alert alert-danger"><strong>Please correct the following errors:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <form method="POST" action="{{ route('clients.collaterals.update', $record->id) }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        @include('clients.collaterals._form')
    </form>
</div></div></div></div>
@endsection
