@extends('layouts.admin')

@section('title', __('connector.monitoring_title').': '.$installation->name)

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-1">{{ $installation->name }}</h1>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge badge-status-{{ $installation->status }}">{{ __('installations.'.$installation->status) }}</span>
                <span class="badge badge-connection-{{ $installation->connection_status }}">{{ __('connector.connection_'.$installation->connection_status) }}</span>
                <code class="small-code">{{ $installation->uid }}</code>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('monitoring.index') }}" class="btn btn-outline-secondary">{{ __('connector.monitoring_title') }}</a>
            @can('commands.view')
                <a href="{{ route('installations.commands.index', $installation) }}" class="btn btn-outline-primary">{{ __('connector.commands_title') }}</a>
            @endcan
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('connector.last_heartbeat') }}</div>
                <div class="fw-semibold">{{ \App\Support\Display::datetime($installation->last_heartbeat_at) ?? '—' }}</div>
                <div class="text-muted small">{{ $installation->last_seen_ip ?? '' }}</div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('connector.handshake_at') }}</div>
                <div class="fw-semibold">{{ \App\Support\Display::datetime($installation->handshake_at) ?? '—' }}</div>
                <div class="text-muted small">{{ __('connector.connector_version') }}: {{ $installation->connector_version ?? '—' }}</div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('connector.heartbeat_interval') }}</div>
                <div class="fw-semibold">{{ $installation->heartbeat_interval_sec }} {{ __('connector.seconds') }}</div>
                <div class="text-muted small">{{ __('connector.offline_after_missed') }}: {{ $installation->offline_after_missed }}</div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('connector.customer') }} / {{ __('connector.product') }}</div>
                <div class="fw-semibold">{{ $installation->customer?->name ?? '—' }}</div>
                <div class="text-muted small">{{ $installation->product?->name ?? '—' }}</div>
            </div></div>
        </div>
    </div>

    @if ($installation->connector_components)
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-transparent">{{ __('installations.components') }}</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead><tr><th>{{ __('products.name') }}</th><th>{{ __('products.type') }}</th><th>{{ __('products.version') }}</th></tr></thead>
                    <tbody>
                        @foreach ($installation->connector_components as $component)
                            <tr>
                                <td>{{ $component['name'] ?? '—' }}</td>
                                <td><span class="badge text-bg-light">{{ $component['type'] ?? '—' }}</span></td>
                                <td>{{ $component['version'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-transparent">{{ __('connector.connection_history') }}</div>
        @if ($history->isEmpty())
            <div class="card-body text-muted">{{ __('connector.no_connection_data') }}</div>
        @else
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead>
                        <tr><th>{{ __('connector.connection_status') }}</th><th>{{ __('connector.from') }}</th><th>{{ __('connector.to') }}</th><th>{{ __('connector.duration') }}</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($history as $row)
                            <tr>
                                <td><span class="badge badge-connection-{{ $row->status }}">{{ __('connector.connection_'.$row->status) }}</span></td>
                                <td>{{ \App\Support\Display::datetime($row->from_at) }}</td>
                                <td>{{ \App\Support\Display::datetime($row->to_at) ?? __('connector.until_now') }}</td>
                                <td class="small">
                                    {{ $row->to_at ? $row->from_at->diffInMinutes($row->to_at).' '.__('connector.minutes') : '—' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-transparent">{{ __('connector.heartbeats') }}</div>
        @if ($heartbeats->isEmpty())
            <div class="card-body text-muted">{{ __('connector.no_connection_data') }}</div>
        @else
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>{{ __('connector.received_at') }}</th>
                            <th>{{ __('connector.health') }}</th>
                            <th>{{ __('connector.app_version') }}</th>
                            <th>{{ __('connector.connector_version') }}</th>
                            <th>IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($heartbeats as $heartbeat)
                            <tr>
                                <td>{{ \App\Support\Display::datetime($heartbeat->received_at) }}</td>
                                <td>
                                    <span class="badge {{ $heartbeat->health === 'ok' ? 'text-bg-success' : 'text-bg-warning' }}">
                                        {{ __('connector.health_'.$heartbeat->health) }}
                                    </span>
                                </td>
                                <td>{{ $heartbeat->app_version ?? '—' }}</td>
                                <td>{{ $heartbeat->connector_version ?? '—' }}</td>
                                <td class="small">{{ $heartbeat->ip ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
