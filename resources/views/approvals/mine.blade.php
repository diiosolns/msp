@extends('layouts.app')
@section('title', 'My Approval Tasks')
@section('content')
<div class="container-xl py-3">
    @include('approvals.partials.header')
    <div class="alert alert-info" role="status">This list contains only tasks you can act on now, based on branch assignment, approval permission, configured monetary limits, maker-checker rules and approval stage.</div>
    @include('approvals.partials.filters', ['filterRoute' => route('approvals.mine'), 'statusOptions' => ['submitted','under_review']])
    @include('approvals.partials.pending-table', ['tableTitle' => 'My actionable approvals'])
</div>
@endsection
