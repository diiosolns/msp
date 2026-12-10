<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Platform Administration / Settings</div>
                <h2 class="page-title">{{ $title }}</h2>
                <div class="text-secondary mt-1">{{ $description ?? 'Manage platform configuration and reference data.' }}</div>
            </div>
            @if(!empty($createRoute))
                <div class="col-auto ms-auto">
                    <a href="{{ route($createRoute) }}" class="btn btn-primary">Add New</a>
                </div>
            @endif
        </div>
    </div>
</div>
