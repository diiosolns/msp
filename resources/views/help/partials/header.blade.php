<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row align-items-center g-3">
            <div class="col">
                <div class="page-pretitle">Microfinance Management System</div>
                <h1 class="page-title">{{ $heading ?? 'Help & Documentation' }}</h1>
                @if(!empty($subheading))<div class="text-secondary mt-1">{{ $subheading }}</div>@endif
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="{{ route('help.index') }}" class="btn btn-outline-secondary">Help centre</a>
                    <a href="{{ route('help.docs.index') }}" class="btn btn-outline-primary">Documentation</a>
                    <a href="{{ route('help.support') }}" class="btn btn-primary">Contact support</a>
                </div>
            </div>
        </div>
    </div>
</div>
