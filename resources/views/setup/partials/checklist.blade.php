{{-- Phase 9C setup checklist. $guide from InstitutionSetupGuide/PlatformSetupGuide; $mode: tenant | platform | platform-self. --}}
@php
    $linkFor = function (array $step) use ($mode, $tenantId) {
        $name = $mode === 'platform' ? $step['platform_route'] : $step['route'];
        if (!$name || !\Illuminate\Support\Facades\Route::has($name)) return null;
        $route = \Illuminate\Support\Facades\Route::getRoutes()->getByName($name);
        if (in_array('tenant', $route->parameterNames(), true)) return route($name, $tenantId);
        return $mode === 'platform' && isset($tenantId) && str_starts_with($name, 'platform.subscriptions') ? route($name, ['tenant_id' => $tenantId]) : route($name);
    };
@endphp
<div class="card mb-3" id="setup-progress">
    <div class="card-body">
        <div class="d-flex align-items-center mb-2">
            <div class="h1 mb-0 me-3" data-setup-percentage>{{ $guide['percentage'] }}%</div>
            <div>
                <div class="fw-bold">{{ $guide['completed'] }} of {{ $guide['total'] }} steps completed</div>
                <div class="text-secondary">
                    @if($guide['next']) Next: {{ $guide['next']['title'] }} @else Setup is complete. @endif
                </div>
            </div>
        </div>
        <div class="progress progress-lg" role="progressbar" aria-label="Setup progress" aria-valuenow="{{ $guide['percentage'] }}" aria-valuemin="0" aria-valuemax="100">
            <div class="progress-bar {{ $guide['percentage'] === 100 ? 'bg-success' : '' }}" style="width: {{ $guide['percentage'] }}%"></div>
        </div>
    </div>
</div>
<div class="card">
    <ol class="list-group list-group-flush list-unstyled mb-0">
        @foreach($guide['steps'] as $i => $step)
            @php $link = $linkFor($step); @endphp
            <li class="list-group-item" data-setup-step="{{ $step['key'] }}" data-done="{{ $step['done'] ? '1' : '0' }}">
                <div class="row align-items-center">
                    <div class="col-auto">
                        @if($step['done'])
                            <span class="avatar bg-success text-white" title="Completed" aria-label="Completed">&#10003;</span>
                        @else
                            <span class="avatar" aria-label="Step {{ $i + 1 }}, not completed">{{ $i + 1 }}</span>
                        @endif
                    </div>
                    <div class="col">
                        <div class="fw-bold {{ $step['done'] ? 'text-secondary' : '' }}">{{ $step['title'] }}
                            @if($step['done'])<span class="badge bg-success-lt ms-2">Completed</span>@endif
                            @if($mode !== 'platform-self')<span class="badge {{ $step['by'] === 'platform' ? 'bg-azure-lt' : 'bg-secondary-lt' }} ms-1">{{ $step['by'] === 'platform' ? 'Done by the platform' : 'Done by the institution' }}</span>@endif
                        </div>
                        <div class="text-secondary small">{{ $step['help'] }}</div>
                    </div>
                    <div class="col-auto">
                        @if($link)<a class="btn {{ $step['done'] ? 'btn-outline-secondary' : 'btn-primary' }} btn-sm" href="{{ $link }}">{{ $step['done'] ? 'Review' : 'Open' }}</a>@endif
                    </div>
                </div>
            </li>
        @endforeach
    </ol>
</div>
