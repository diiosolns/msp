@extends('layouts.app')
@section('title', 'Edit Branch Assignment')
@section('content')
<div class="container-xl">
    <div class="page-header d-print-none"><div class="row"><div class="col"><div class="page-pretitle">Branch management</div><h2 class="page-title">Change Primary Assignment</h2></div></div></div>
    @include('branches.assignments.partials.alerts')
    @if($assignment->ended_at)
        <div class="alert alert-warning">This assignment has ended and cannot be changed.</div>
        <a href="{{ route('branches.assignments.show',$assignment->id) }}" class="btn">Back to details</a>
    @else
        <form method="POST" action="{{ route('branches.assignments.update',$assignment->id) }}">
            @csrf @method('PUT')
            <input type="hidden" name="is_primary" value="0">
            @include('branches.assignments.partials.form', ['editing'=>true])
        </form>
    @endif
</div>
@endsection
