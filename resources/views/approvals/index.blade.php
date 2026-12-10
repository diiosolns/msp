@extends('layouts.app')
@section('title', 'Approval Queue')
@section('content')
<div class="container-xl py-3">
    @include('approvals.partials.header')
    <div class="row row-cards mb-3">
        <div class="col-sm-6 col-lg-4"><div class="card card-sm"><div class="card-body"><div class="subheader">Pending applications · permitted branches</div><div class="h2 mb-0">{{ number_format($pendingCount) }}</div></div></div></div>
        <div class="col-sm-6 col-lg-4"><div class="card card-sm"><div class="card-body"><div class="subheader">Actionable on this page</div><div class="h2 mb-0 text-green">{{ number_format($actionableOnPage) }}</div></div></div></div>
        <div class="col-sm-6 col-lg-4"><div class="card card-sm"><div class="card-body"><div class="subheader">Decision records · permitted branches</div><div class="h2 mb-0">{{ number_format($historyCount) }}</div></div></div></div>
    </div>
    @include('approvals.partials.filters', ['filterRoute' => route('approvals.index'), 'statusOptions' => ['submitted','under_review']])
    @include('approvals.partials.pending-table', ['tableTitle' => 'Pending approval register'])
</div>
@endsection
