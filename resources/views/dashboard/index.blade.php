@extends('layouts.admin')

@section('title', __('iam.dashboard.title'))

@section('content')
    <h1 class="h4 mb-2">{{ __('iam.dashboard.title') }}</h1>
    <p class="text-muted small">{{ __('monitoring.dash_cache_note') }}</p>

    {{-- التنبيهات غير المقروءة — بند M10: «تنبيهات» --}}
    @if ($metrics['alerts']['unread'] > 0)
        <div class="alert alert-warning d-flex justify-content-between align-items-center py-2">
            <span>{{ __('monitoring.alerts_unread_banner', ['count' => $metrics['alerts']['unread'], 'critical' => $metrics['alerts']['critical_unread']]) }}</span>
            <a href="{{ route('alerts.index') }}" class="btn btn-sm btn-outline-dark">{{ __('monitoring.alerts_view_all') }}</a>
        </div>
    @endif

    {{-- بطاقات المستخدمين — M1 محفوظة --}}
    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('iam.dashboard.users_total') }}</div>
                <div class="fs-3 fw-bold">{{ $metrics['users']['total'] }}</div>
            </div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('iam.dashboard.users_active') }}</div>
                <div class="fs-3 fw-bold text-success">{{ $metrics['users']['active'] }}</div>
            </div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('iam.dashboard.roles_count') }}</div>
                <div class="fs-3 fw-bold">{{ $metrics['users']['roles'] }}</div>
            </div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('iam.dashboard.two_factor_count') }}</div>
                <div class="fs-3 fw-bold">{{ $metrics['users']['two_factor'] }}</div>
            </div></div>
        </div>
    </div>

    {{-- بطاقة العملاء والتثبيتات وOnline/Offline — مواصفات البناء §Dashboard --}}
    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('monitoring.dash_customers') }}</div>
                <div class="fs-3 fw-bold">{{ $metrics['customers']['total'] }}</div>
                <div class="small text-muted mt-1">
                    {{ __('monitoring.dash_customers_active') }}: <span class="text-success fw-bold">{{ $metrics['customers']['active'] }}</span>
                    · {{ __('monitoring.dash_customers_archived') }}: <span class="fw-bold">{{ $metrics['customers']['archived'] }}</span>
                </div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('monitoring.dash_installations') }}</div>
                <div class="fs-3 fw-bold">{{ $metrics['installations']['total'] }}</div>
                <div class="small text-muted mt-1">
                    @foreach ($metrics['installations']['by_status'] as $status => $count)
                        <span class="badge text-bg-light border me-1">{{ __('installations.'.$status) }}: {{ $count }}</span>
                    @endforeach
                </div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">Online / Offline</div>
                <div class="fs-3 fw-bold">
                    <span class="text-success">{{ $metrics['installations']['online'] }}</span>
                    <span class="text-danger">/ {{ $metrics['installations']['offline'] }}</span>
                </div>
                <div class="small text-muted mt-1">
                    {{ __('monitoring.dash_installations_never_connected') }}: {{ $metrics['installations']['never_connected'] }}
                    @can('monitoring.view')
                        · <a href="{{ route('monitoring.index') }}">{{ __('connector.monitoring_title') }}</a>
                    @endcan
                </div>
            </div></div>
        </div>
    </div>

    {{-- التراخيص والاشتراكات والدعم والتنبيهات --}}
    <div class="row g-3 mb-4">
        <div class="col-md-3 col-6">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('monitoring.dash_licenses') }}</div>
                <div class="fs-4 fw-bold">
                    <span class="text-success">{{ $metrics['licenses']['active'] }}</span>
                    @if ($metrics['licenses']['grace'] > 0)<span class="text-warning">/ {{ $metrics['licenses']['grace'] }}</span>@endif
                    <span class="text-body-tertiary">/ {{ $metrics['licenses']['expired'] }}</span>
                </div>
                <div class="small text-muted mt-1">
                    {{ __('monitoring.dash_licenses_expiring', ['days' => $metrics['window_days']]) }}: <span class="fw-bold">{{ $metrics['licenses']['expiring_in_window'] }}</span>
                </div>
            </div></div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('monitoring.dash_subscriptions') }}</div>
                <div class="fs-4 fw-bold">
                    <span class="text-success">{{ $metrics['subscriptions']['active'] }}</span>
                    <span class="text-body-tertiary">/ {{ $metrics['subscriptions']['expired'] }}</span>
                </div>
                <div class="small text-muted mt-1">
                    {{ __('monitoring.dash_subscriptions_expiring', ['days' => $metrics['window_days']]) }}: <span class="fw-bold">{{ $metrics['subscriptions']['expiring_in_window'] }}</span>
                </div>
            </div></div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('monitoring.dash_support') }}</div>
                <div class="fs-4 fw-bold">{{ $metrics['support']['active'] }}</div>
                <div class="small text-muted mt-1">
                    {{ __('monitoring.dash_support_awaiting') }}: <span class="fw-bold">{{ $metrics['support']['awaiting_approval'] }}</span>
                </div>
            </div></div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('monitoring.dash_alerts') }}</div>
                <div class="fs-4 fw-bold">
                    <span class="{{ $metrics['alerts']['unread'] > 0 ? 'text-danger' : '' }}">{{ $metrics['alerts']['unread'] }}</span>
                </div>
                <div class="small text-muted mt-1">
                    {{ __('monitoring.dash_alerts_critical') }}: <span class="fw-bold">{{ $metrics['alerts']['critical_unread'] }}</span>
                </div>
            </div></div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        {{-- تراخيص قاربت الانتهاء --}}
        @can('licenses.view')
            <div class="col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header"><strong>{{ __('monitoring.dash_expiring_licenses') }}</strong></div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 align-middle">
                            <thead><tr>
                                <th>{{ __('monitoring.dash_col_license') }}</th>
                                <th>{{ __('monitoring.dash_ends_at') }}</th>
                                <th>{{ __('monitoring.dash_customers') }}</th>
                            </tr></thead>
                            <tbody>
                            @forelse ($metrics['lists']['expiring_licenses'] as $license)
                                <tr>
                                    <td>
                                        <a href="{{ route('licenses.show', $license) }}">{{ $license->installation?->name ?? $license->id }}</a>
                                        <div class="small text-muted">{{ __('monitoring.dash_days_left', ['days' => now()->diffInDays($license->ends_at) + 1]) }}</div>
                                    </td>
                                    <td class="small">{{ \App\Support\Display::datetime($license->ends_at) }}</td>
                                    <td class="small">{{ $license->installation?->customer?->name }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-muted text-center">—</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endcan

        {{-- اشتراكات قاربت الانتهاء --}}
        @can('subscriptions.view')
            <div class="col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header"><strong>{{ __('monitoring.dash_expiring_subscriptions') }}</strong></div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 align-middle">
                            <thead><tr>
                                <th>{{ __('monitoring.dash_col_subscription') }}</th>
                                <th>{{ __('monitoring.dash_ends_at') }}</th>
                                <th>{{ __('monitoring.dash_customers') }}</th>
                            </tr></thead>
                            <tbody>
                            @forelse ($metrics['lists']['expiring_subscriptions'] as $subscription)
                                <tr>
                                    <td>
                                        <a href="{{ route('subscriptions.show', $subscription) }}">{{ $subscription->installation?->name ?? $subscription->id }}</a>
                                        <div class="small text-muted">{{ __('monitoring.dash_days_left', ['days' => now()->diffInDays($subscription->period_end) + 1]) }}</div>
                                    </td>
                                    <td class="small">{{ \App\Support\Display::datetime($subscription->period_end) }}</td>
                                    <td class="small">{{ $subscription->installation?->customer?->name }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-muted text-center">—</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endcan

        {{-- جلسات الدعم النشطة --}}
        @can('support.view')
            <div class="col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header"><strong>{{ __('monitoring.dash_active_sessions') }}</strong></div>
                    <ul class="list-group list-group-flush">
                        @forelse ($metrics['lists']['active_sessions'] as $session)
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <span>
                                    <a href="{{ route('support.sessions.show', $session) }}">{{ $session->installation?->name }}</a>
                                    <div class="small text-muted">{{ __('monitoring.dash_agent') }}: {{ $session->agent?->name }}</div>
                                </span>
                                <span class="small text-muted">{{ \App\Support\Display::datetime($session->expires_at) }}</span>
                            </li>
                        @empty
                            <li class="list-group-item text-muted text-center">—</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        @endcan

        {{-- أحدث التنبيهات --}}
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>{{ __('monitoring.dash_recent_alerts') }}</strong>
                    <a href="{{ route('alerts.index') }}" class="small">{{ __('monitoring.alerts_title') }}</a>
                </div>
                <ul class="list-group list-group-flush">
                    @forelse ($metrics['lists']['recent_alerts'] as $alert)
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <span>
                                <span class="badge {{ ['info' => 'text-bg-secondary', 'warning' => 'text-bg-warning', 'critical' => 'text-bg-danger'][$alert->severity] ?? 'text-bg-secondary' }} me-1">{{ __('monitoring.severity_'.$alert->severity) }}</span>
                                {{ $alert->title }}
                                @if ($alert->acknowledged_at)
                                    <span class="badge text-bg-light border ms-1">{{ __('monitoring.alerts_state_acknowledged') }}</span>
                                @endif
                            </span>
                            <span class="text-muted small">{{ \App\Support\Display::datetime($alert->created_at) }}</span>
                        </li>
                    @empty
                        <li class="list-group-item text-muted text-center">—</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>

    {{-- آخر 20 حدثاً من Audit — مواصفات البناء §Dashboard — بقراءة خادمية فقط (§0.1-7) --}}
    @can('audit.view')
    <div class="card shadow-sm mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <strong>{{ __('monitoring.dash_recent_audit') }}</strong>
            <a href="{{ route('audit.index') }}" class="small">{{ __('iam.nav.audit') }}</a>
        </div>
        <ul class="list-group list-group-flush">
            @forelse ($metrics['lists']['recent_audit'] as $log)
                <li class="list-group-item d-flex justify-content-between align-items-center">
                    <span>{{ __('audit.actions.'.$log->action) }}</span>
                    <span class="text-muted small">{{ __('audit.actor_types.'.$log->actor_type) }} · {{ \App\Support\Display::datetime($log->occurred_at) }}</span>
                </li>
            @empty
                <li class="list-group-item text-muted text-center">—</li>
            @endforelse
        </ul>
    </div>
    @endcan

    <nav class="mt-4">
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('iam.nav.logout') }}</button>
        </form>
    </nav>
@endsection
