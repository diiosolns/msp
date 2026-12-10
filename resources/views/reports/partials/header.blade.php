<div class="page-header d-print-none mb-4">
    <div class="container-xl">
        <div class="row align-items-center">
            <div class="col"><div class="page-pretitle">Institutional reporting</div>
                <h2 class="page-title">{{ $title }}</h2>
                @if(!empty($subtitle)) <div class="text-secondary mt-1">{{ $subtitle }}</div> @endif
            </div>
            <div class="col-auto ms-auto d-print-none">
                <a class="btn btn-outline-secondary" href="{{ route('reports.index') }}"><i class="ti ti-arrow-left me-1"></i> All reports</a>
            </div>
        </div>
    </div>
</div>
