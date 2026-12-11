@extends('layouts.app')
@section('title', 'Reports & Analytics')
@section('content')
@include('reports.partials.header', ['title' => 'Reports & Analytics', 'subtitle' => 'Institution and branch performance, finance and regulatory monitoring'])
<div class="page-body"><div class="container-xl">
    <div class="alert alert-info"><i class="ti ti-shield-lock me-2"></i>
        {{ $ownerScope ? 'Institution-wide access: all-branch and individual-branch reports are available.' : 'Reports are restricted to your assigned branches and permissions.' }}
    </div>
    <div class="row row-cards">
        @if(empty($available))
            <div class="col-12"><div class="empty"><p class="empty-title">No reports are assigned to your role</p>
                <p class="empty-subtitle text-secondary">Ask an institution administrator to grant a specific report permission.</p></div></div>
        @endif
        @foreach($available as $type => $definition)
            <div class="col-md-6 col-xl-4"><div class="card h-100">
                <div class="card-body"><div class="d-flex align-items-center mb-3">
                    <span class="avatar bg-primary-lt"><i class="ti ti-chart-bar"></i></span>
                    <div class="ms-3"><h3 class="card-title mb-0">{{ $definition['title'] }}</h3>
                    <div class="text-secondary small">{{ ucfirst($type) }}</div></div></div>
                    <p class="text-secondary">{{ $definition['description'] }}</p>
                </div>
                <div class="card-footer"><a class="btn btn-primary w-100" href="{{ route('reports.'.$type.'.index') }}">Open report <i class="ti ti-arrow-right ms-2"></i></a></div>
            </div></div>
        @endforeach
        @if($canSeeExports)
        <div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-body">
            <h3 class="card-title"><i class="ti ti-download me-2"></i>Export history</h3>
            <p class="text-secondary">Review the downloadable report audit trail.</p></div>
            <div class="card-footer"><a href="{{ route('reports.exports.index') }}" class="btn btn-outline-primary w-100">View export history</a></div>
        </div></div>
        @endif
    </div>
</div></div>
@endsection
