@extends('layouts.tenant')
@section('title', 'New Loan Application')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center g-2"><div class="col"><div class="page-pretitle">Loans / Applications</div><h2 class="page-title">New Loan Application</h2><div class="text-secondary mt-1">Application number and interest rate are assigned automatically.</div></div><div class="col-auto ms-auto"><a href="{{ route('loans.applications.index') }}" class="btn btn-outline-secondary">Back to Applications</a></div></div></div></div>
<div class="page-body"><div class="container-xl"><div class="row justify-content-center"><div class="col-xl-11">
    @if($errors->any())<div class="alert alert-danger"><strong>Please correct these errors:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form action="{{ route('loans.applications.store') }}" method="POST" enctype="multipart/form-data">@csrf
        @include('loans.applications._form')
    </form>
</div></div></div></div>
@endsection
