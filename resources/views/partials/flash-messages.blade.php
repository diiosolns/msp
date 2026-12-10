@if(session()->has('success') || session()->has('error') || session()->has('warning') || session()->has('info'))
    <div class="container-xl pt-3">
        @foreach(['success' => 'success', 'error' => 'danger', 'warning' => 'warning', 'info' => 'info'] as $key => $color)
            @if(session()->has($key))
                <div class="alert alert-{{ $color }} alert-dismissible" role="alert">
                    <div>{{ session($key) }}</div>
                    <a class="btn-close" data-bs-dismiss="alert" aria-label="Close"></a>
                </div>
            @endif
        @endforeach
    </div>
@endif
