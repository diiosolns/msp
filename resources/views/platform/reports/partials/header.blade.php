<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Platform Administration / Reports</div>
                <h2 class="page-title">{{ $title }}</h2>
                @if(!empty($description))
                    <div class="text-secondary mt-1">{{ $description }}</div>
                @endif
            </div>
            <div class="col-auto ms-auto d-print-none">
                <a href="{{ route('platform.reports.index') }}" class="btn btn-outline-secondary">All Reports</a>
                <a href="{{ route('platform.reports.create') }}" class="btn btn-primary">Generate Report</a>
            </div>
        </div>
    </div>
</div>
