<div class="page-header d-print-none mb-3">
    <div class="container-xl px-0">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Microfinance / Institution operations</div>
                <h2 class="page-title">Approval Workbench</h2>
                <div class="text-secondary mt-1">{{ $ownerScope ? 'Institution-wide approval oversight' : 'Approvals for your assigned branches' }}</div>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="{{ route('approvals.index') }}" class="btn {{ request()->routeIs('approvals.index') ? 'btn-primary' : 'btn-outline-primary' }}">All pending</a>
                    <a href="{{ route('approvals.mine') }}" class="btn {{ request()->routeIs('approvals.mine') ? 'btn-primary' : 'btn-outline-primary' }}">My actionable queue</a>
                    <a href="{{ route('approvals.history') }}" class="btn {{ request()->routeIs('approvals.history') ? 'btn-primary' : 'btn-outline-primary' }}">Decision history</a>
                </div>
            </div>
        </div>
    </div>
</div>
@if(session('success'))<div class="alert alert-success alert-dismissible" role="alert">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>@endif
@if($errors->any())<div class="alert alert-danger" role="alert"><strong>Please review the following:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
