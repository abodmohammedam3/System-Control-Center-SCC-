@extends('layouts.admin')

@section('title', __('connector.monitoring_title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-0">{{ __('connector.monitoring_title') }}</h1>
            <p class="text-muted small mb-0">{{ __('connector.monitoring_subtitle') }}</p>
        </div>
    </div>

    {{-- مركز التنبيهات — M10: شريط التنبيهات غير المقروءة --}}
    <div class="alert alert-{{ $unreadCount > 0 ? 'warning' : 'light border' }} d-flex justify-content-between align-items-center py-2 mb-3">
        <span>
            {{ __('monitoring.dash_alerts') }}:
            <strong>{{ $unreadCount }}</strong>
            {{ __('monitoring.dash_alerts_unread') }}
        </span>
        <a href="{{ route('alerts.index') }}" class="btn btn-sm btn-outline-dark">{{ __('monitoring.alerts_view_all') }}</a>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card shadow-sm h-100 border-start border-success border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('connector.connection_online') }}</div>
                    <div class="fs-3 fw-bold text-success">{{ $counts['online'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm h-100 border-start border-danger border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('connector.connection_offline') }}</div>
                    <div class="fs-3 fw-bold text-danger">{{ $counts['offline'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm h-100 border-start border-secondary border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('connector.connection_never_connected') }}</div>
                    <div class="fs-3 fw-bold text-secondary">{{ $counts['never_connected'] }}</div>
                </div>
            </div>
        </div>
    </div>

    <form method="GET" action="{{ route('monitoring.index') }}" class="row g-2 mb-3">
        <div class="col-md-3 col-lg-2">
            <select name="status" class="form-select" onchange="this.form.submit()">
                <option value="">{{ __('installations.all') }}</option>
                @foreach (\App\Modules\Installations\Models\Installation::CONNECTION_STATUSES as $s)
                    <option value="{{ $s }}" @selected($statusFilter === $s)>{{ __('connector.connection_'.$s) }}</option>
                @endforeach
            </select>
        </div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ __('connector.installation') }}</th>
                        <th>{{ __('connector.customer') }}</th>
                        <th>{{ __('connector.product') }}</th>
                        <th>{{ __('connector.connection_status') }}</th>
                        <th>{{ __('connector.last_heartbeat') }}</th>
                        <th>{{ __('connector.connector_version') }}</th>
                        <th>{{ __('connector.offline_after') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($installations as $installation)
                        <tr>
                            <td>
                                <a href="{{ route('monitoring.show', $installation) }}" class="fw-semibold text-decoration-none">{{ $installation->name }}</a>
                                <div><code class="small-code">{{ $installation->uid }}</code></div>
                            </td>
                            <td>{{ $installation->customer?->name ?? '—' }}</td>
                            <td>{{ $installation->product?->name ?? '—' }}</td>
                            <td><span class="badge badge-connection-{{ $installation->connection_status }}">{{ __('connector.connection_'.$installation->connection_status) }}</span></td>
                            <td>{{ \App\Support\Display::datetime($installation->last_heartbeat_at) ?? '—' }}</td>
                            <td>{{ $installation->connector_version ?? '—' }}</td>
                            <td class="small">
                                {{ ceil($installation->heartbeat_interval_sec * $installation->offline_after_missed / 60) }} {{ __('connector.minutes') }}
                            </td>
                            <td class="text-end">
                                <a href="{{ route('installations.commands.index', $installation) }}" class="btn btn-sm btn-outline-secondary">{{ __('connector.commands_title') }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">{{ __('installations.none') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $installations->links() }}</div>
@endsection
