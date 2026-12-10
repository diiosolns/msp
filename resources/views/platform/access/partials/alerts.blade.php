@if(session('success'))
    <div class="alert alert-success alert-dismissible" role="alert">
        <div>{{ session('success') }}</div>
        <a class="btn-close" data-bs-dismiss="alert" aria-label="Close"></a>
    </div>
@endif
@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <div class="fw-bold mb-1">Please correct the following:</div>
        <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
