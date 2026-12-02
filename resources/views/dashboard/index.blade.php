@extends('layouts.admin')

@section('title', __('iam.dashboard.title'))

@section('content')
    <h1 class="h4 mb-3">{{ __('iam.dashboard.title') }}</h1>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('iam.dashboard.users_total') }}</div>
                <div class="fs-3 fw-bold">{{ $usersTotal }}</div>
            </div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('iam.dashboard.users_active') }}</div>
                <div class="fs-3 fw-bold text-success">{{ $usersActive }}</div>
            </div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('iam.dashboard.roles_count') }}</div>
                <div class="fs-3 fw-bold">{{ $rolesCount }}</div>
            </div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('iam.dashboard.two_factor_count') }}</div>
                <div class="fs-3 fw-bold">{{ $twoFactorCount }}</div>
            </div></div>
        </div>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <strong>{{ __('iam.dashboard.recent_audit') }}</strong>
            @can('audit.view')
                <a href="{{ route('audit.index') }}" class="small">{{ __('iam.nav.audit') }}</a>
            @endcan
        </div>
        <ul class="list-group list-group-flush">
            @forelse ($recentAudit as $log)
                <li class="list-group-item d-flex justify-content-between align-items-center">
                    <span>{{ __('audit.actions.'.$log->action) ?? $log->action }}</span>
                    <span class="text-muted small">{{ __('audit.actor_types.'.$log->actor_type) }} · {{ \App\Support\Display::datetime($log->occurred_at) }}</span>
                </li>
            @empty
                <li class="list-group-item text-muted text-center">—</li>
            @endforelse
        </ul>
    </div>

    <div class="alert alert-light border text-muted small mb-0">{{ __('iam.dashboard.placeholder_note') }}</div>

    <nav class="mt-4">
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="btn btn-outline-danger btn-sm">{{ __('iam.nav.logout') }}</button>
        </form>
    </nav>
@endsection
