@extends('layouts.admin')

@section('title', __('monitoring.alerts_title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-0">{{ __('monitoring.alerts_title') }}</h1>
            <p class="text-muted small mb-0">{{ __('monitoring.alerts_subtitle') }}</p>
        </div>
        @if ($unreadCount > 0)
            <span class="badge text-bg-danger fs-6">{{ __('monitoring.dash_alerts_unread') }}: {{ $unreadCount }}</span>
        @endif
    </div>

    @if (session('status'))
        <div class="alert alert-success py-2">{{ session('status') }}</div>
    @endif

    {{-- الفلاتر: النوع/الشدة/الحالة --}}
    <form method="GET" action="{{ route('alerts.index') }}" class="row g-2 mb-3">
        <div class="col-md-3">
            <label class="form-label small text-muted">{{ __('monitoring.alerts_filter_type') }}</label>
            <select name="type" class="form-select">
                <option value="">{{ __('monitoring.alerts_state_all') }}</option>
                @foreach (\App\Modules\Monitoring\Models\Alert::TYPES as $t)
                    <option value="{{ $t }}" @selected($type === $t)>{{ __('monitoring.type_'.$t) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small text-muted">{{ __('monitoring.alerts_filter_severity') }}</label>
            <select name="severity" class="form-select">
                <option value="">{{ __('monitoring.alerts_state_all') }}</option>
                @foreach (\App\Modules\Monitoring\Models\Alert::SEVERITIES as $s)
                    <option value="{{ $s }}" @selected($severity === $s)>{{ __('monitoring.severity_'.$s) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small text-muted">{{ __('monitoring.alerts_filter_state') }}</label>
            <select name="state" class="form-select">
                <option value="">{{ __('monitoring.alerts_state_all') }}</option>
                <option value="unread" @selected($state === 'unread')>{{ __('monitoring.alerts_state_unread') }}</option>
                <option value="acknowledged" @selected($state === 'acknowledged')>{{ __('monitoring.alerts_state_acknowledged') }}</option>
            </select>
        </div>
        <div class="col-md-3 d-flex align-items-end gap-2">
            <button type="submit" class="btn btn-outline-secondary">{{ __('monitoring.alerts_filter_button') }}</button>
            <a href="{{ route('alerts.index') }}" class="btn btn-link">{{ __('monitoring.alerts_filter_reset') }}</a>
        </div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ __('monitoring.alerts_col_severity') }}</th>
                        <th>{{ __('monitoring.alerts_col_type') }}</th>
                        <th>{{ __('monitoring.alerts_col_title') }}</th>
                        <th>{{ __('monitoring.alerts_col_installation') }}</th>
                        <th>{{ __('monitoring.alerts_col_time') }}</th>
                        <th>{{ __('monitoring.alerts_col_email') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($alerts as $alert)
                        <tr class="{{ $alert->acknowledged_at ? 'text-muted' : ($alert->severity === 'critical' ? 'table-danger' : '') }}">
                            <td>
                                <span class="badge {{ ['info' => 'text-bg-secondary', 'warning' => 'text-bg-warning', 'critical' => 'text-bg-danger'][$alert->severity] ?? 'text-bg-secondary' }}">
                                    {{ __('monitoring.severity_'.$alert->severity) }}
                                </span>
                            </td>
                            <td class="small">{{ __('monitoring.type_'.$alert->type) }}</td>
                            <td>
                                {{ $alert->title }}
                                @if ($alert->acknowledged_at)
                                    <div class="small text-muted">{{ __('monitoring.alerts_acknowledged_at', ['name' => $alert->acknowledgedBy?->name ?? '—', 'at' => \App\Support\Display::datetime($alert->acknowledged_at)]) }}</div>
                                @endif
                            </td>
                            <td class="small">
                                @if ($alert->installation)
                                    <a href="{{ route('monitoring.show', $alert->installation) }}">{{ $alert->installation->name }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="small text-muted">{{ \App\Support\Display::datetime($alert->created_at) }}</td>
                            <td class="small">
                                @if ($alert->email_queued_at)
                                    <span class="badge text-bg-light border">{{ __('monitoring.alerts_email_queued') }}</span>
                                @else
                                    <span class="text-muted">{{ __('monitoring.alerts_email_skipped') }}</span>
                                @endif
                            </td>
                            <td class="text-end">
                                @if (! $alert->acknowledged_at)
                                    @can('monitoring.acknowledge')
                                        <form method="POST" action="{{ route('alerts.acknowledge', $alert) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-primary">{{ __('monitoring.alerts_ack_button') }}</button>
                                        </form>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">{{ __('monitoring.alerts_empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $alerts->links() }}</div>
@endsection
