@extends('layouts.tenant')
@section('title', 'Edit Loan Appraisal')
@section('content')
<div class="page-header d-print-none"><div class="container-xl"><div class="page-pretitle">Loans / Appraisals</div><h2 class="page-title">Edit Appraisal #{{ $record->id }}</h2></div></div>
<div class="page-body"><div class="container-xl"><form method="POST" action="{{ route('loans.appraisals.update', $record->id) }}">@csrf @method('PUT') @include('loans.appraisals._form')</form></div></div>
@endsection
