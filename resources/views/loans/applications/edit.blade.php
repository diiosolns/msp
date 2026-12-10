@extends('layouts.tenant')
@section('title', 'Edit Loan Application')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="row align-items-center g-2"><div class="col"><div class="page-pretitle">Loans / Applications</div><h2 class="page-title">Edit {{ $record->application_number }}</h2><div class="text-secondary mt-1">Update draft details, pledged securities and supporting documents.</div></div><div class="col-auto ms-auto"><a href="{{ route('loans.applications.show', $record->id) }}" class="btn btn-outline-secondary">Back to Application</a></div></div></div></div>
<div class="page-body"><div class="container-xl"><div class="row justify-content-center"><div class="col-xl-11">
    @if($errors->any())<div class="alert alert-danger"><strong>Please correct these errors:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form action="{{ route('loans.applications.update', $record->id) }}" method="POST" enctype="multipart/form-data">@csrf @method('PUT')
        @include('loans.applications._form')
    </form>
</div></div></div></div>
@endsection
