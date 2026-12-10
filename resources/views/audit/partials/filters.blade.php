@php($isSecurity = $type === 'security')
<div class="modal modal-blur fade" id="logFilters" tabindex="-1" aria-hidden="true">
<div class="modal-dialog modal-lg modal-dialog-centered"><form method="GET" action="{{ $isSecurity ? route('audit.security.index') : route('audit.index') }}" class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Filter {{ $isSecurity ? 'security events' : 'audit logs' }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body"><div class="row g-3">
        <div class="col-md-12"><label class="form-label">Search</label><input name="q" class="form-control" maxlength="160" value="{{ $filters['q'] ?? '' }}" placeholder="Action, entity, IP address, correlation ID"></div>
        @if($isSecurity)
            <div class="col-md-6"><label class="form-label">Event type</label><input name="event_type" class="form-control" value="{{ $filters['event_type'] ?? '' }}"></div>
            <div class="col-md-6"><label class="form-label">Severity</label><select name="severity" class="form-select"><option value="">All severities</option>@foreach(['info','low','medium','high','critical'] as $severity)<option value="{{ $severity }}" @selected(($filters['severity'] ?? '') === $severity)>{{ ucfirst($severity) }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label">User ID</label><input type="number" min="1" name="user_id" class="form-control" value="{{ $filters['user_id'] ?? '' }}"></div>
        @else
            <div class="col-md-6"><label class="form-label">Action</label><input name="action" class="form-control" value="{{ $filters['action'] ?? '' }}"></div>
            <div class="col-md-6"><label class="form-label">Entity type</label><input name="entity_type" class="form-control" value="{{ $filters['entity_type'] ?? '' }}"></div>
            <div class="col-md-6"><label class="form-label">Actor user ID</label><input type="number" min="1" name="actor_user_id" class="form-control" value="{{ $filters['actor_user_id'] ?? '' }}"></div>
            <div class="col-md-6"><label class="form-label">Correlation ID</label><input name="correlation_id" class="form-control" value="{{ $filters['correlation_id'] ?? '' }}"></div>
        @endif
        <div class="col-md-6"><label class="form-label">From date</label><input type="date" name="from" class="form-control" value="{{ $filters['from'] ?? '' }}"></div>
        <div class="col-md-6"><label class="form-label">To date</label><input type="date" name="to" class="form-control" value="{{ $filters['to'] ?? '' }}"></div>
        <div class="col-md-6"><label class="form-label">Records per page</label><select name="per_page" class="form-select">@foreach([10,25,50,100] as $n)<option value="{{ $n }}" @selected((int)($filters['per_page'] ?? 25) === $n)>{{ $n }}</option>@endforeach</select></div>
    </div></div>
    <div class="modal-footer"><a class="btn btn-link" href="{{ $isSecurity ? route('audit.security.index') : route('audit.index') }}">Reset</a><button class="btn btn-primary" type="submit">Apply filters</button></div>
</form></div></div>
