@extends('layouts.app')
@section('title', 'Dashboard access restricted')
@section('content')
<div class="page-body"><div class="container-xl py-5">
    <div class="empty">
        <div class="empty-icon"><svg xmlns="http://www.w3.org/2000/svg" class="icon icon-lg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l9 4v5c0 5 -4 8 -9 9c-5 -1 -9 -4 -9 -9v-5z"/><path d="M9 12h6"/></svg></div>
        <p class="empty-title">Dashboard access restricted</p>
        <p class="empty-subtitle text-secondary">{{ $reason ?? 'You do not have dashboard permission.' }}</p>
        <div class="empty-action"><a href="{{ url('/') }}" class="btn btn-primary">Return to home</a></div>
    </div>
</div></div>
@endsection
