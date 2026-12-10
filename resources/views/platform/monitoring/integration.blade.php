@extends('layouts.platform')

@section('title', 'Integration Details')

@section('content')
    @include('platform.monitoring.partials.header', [
        'title' => 'Integration Details',
        'description' => 'Review integration metadata and administrative enablement.'
    ])

    <div class="page-body">
        <div class="container-xl">
            @include('platform.monitoring.partials.navigation')
            @include('platform.monitoring.partials.alerts')

            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        {{ $integration->display_name ?: $integration->provider }}
                    </h3>
                </div>

                <div class="card-body">
                    <dl class="row">
                        <dt class="col-md-3">Institution</dt>
                        <dd class="col-md-9">
                            {{ $integration->legal_name ?? 'Tenant #'.$integration->tenant_id }}
                        </dd>

                        <dt class="col-md-3">Provider</dt>
                        <dd class="col-md-9">{{ $integration->provider }}</dd>

                        <dt class="col-md-3">Type</dt>
                        <dd class="col-md-9">{{ $integration->integration_type }}</dd>

                        <dt class="col-md-3">Status</dt>
                        <dd class="col-md-9">{{ ucfirst($integration->status) }}</dd>

                        <dt class="col-md-3">Last Synchronization</dt>
                        <dd class="col-md-9">
                            {{ $integration->last_synced_at ?? 'Not recorded' }}
                        </dd>

                        <dt class="col-md-3">Credentials</dt>
                        <dd class="col-md-9">Protected — never displayed</dd>

                        <dt class="col-md-3">Webhook Secret</dt>
                        <dd class="col-md-9">Protected — never displayed</dd>
                    </dl>

                    <hr>

                    <h4>Administrative Status</h4>
                    <p class="text-secondary small">
                        Changing status only updates the stored status;
                        external provider operations are not performed.
                    </p>

                    <form
                        method="POST"
                        action="{{ route('platform.monitoring.integrations.status', $integration->id) }}"
                        class="d-flex gap-2 align-items-center"
                    >
                        @csrf
                        @method('PATCH')

                        <select name="status" class="form-select w-auto">
                            <option value="active" @selected($integration->status === 'active')>
                                Active
                            </option>
                            <option value="disabled" @selected($integration->status === 'disabled')>
                                Disabled
                            </option>
                        </select>

                        <button
                            type="submit"
                            class="btn btn-primary"
                            onclick="return confirm('Change the integration status?')"
                        >
                            Update Status
                        </button>

                        <a href="{{ route('platform.monitoring.integrations') }}" class="btn">
                            Back
                        </a>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection