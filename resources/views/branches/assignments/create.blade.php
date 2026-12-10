@extends('layouts.app')
@section('title', 'Assign User to Branch')
@section('content')
<div class="container-xl">
    <div class="page-header d-print-none"><div class="row"><div class="col"><div class="page-pretitle">Branch management</div><h2 class="page-title">Assign User to Branch</h2></div></div></div>
    @include('branches.assignments.partials.alerts')
    <form method="POST" action="{{ route('branches.assignments.store') }}">
        @csrf
        @include('branches.assignments.partials.form', ['editing'=>false])
    </form>
</div>
@endsection
