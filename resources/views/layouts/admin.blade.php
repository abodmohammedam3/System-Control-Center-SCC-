<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'لوحة التحكم') — {{ __('common.app_name') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css" rel="stylesheet" integrity="sha384-dpuaG1suU0eT09tx5plTaGMLBsfDLzUCCUXOY2j/LSvXYuG6Bqs43ALlhIqAJVRb" crossorigin="anonymous">
    <style>
        .sidebar { width: 250px; min-height: 100vh; }
        .sidebar .nav-link { color: rgba(255,255,255,.85); }
        .sidebar .nav-link.active, .sidebar .nav-link:hover { color: #fff; background: rgba(255,255,255,.12); }
        .badge-status-active { background-color: #198754; }
        .badge-status-disabled { background-color: #6c757d; }
        .badge-status-archived { background-color: #343a40; }
        .badge-status-draft { background-color: #6c757d; }
        .badge-status-retired { background-color: #343a40; }
        .badge-status-suspended { background-color: #dc3545; }
        .badge-status-maintenance { background-color: #ffc107; color: #212529; }
        .badge-status-expired { background-color: #adb5bd; }
        .badge-status-pending_activation { background-color: #0d6efd; }
        .badge-status-rotating { background-color: #fd7e14; }
        .badge-status-revoked { background-color: #dc3545; }
        .badge-status-planned { background-color: #6f42c1; }
        .badge-status-deployed { background-color: #198754; }
        .badge-status-degraded { background-color: #ffc107; color: #212529; }
        .badge-status-offline { background-color: #6c757d; }
        .badge-status-decommissioned { background-color: #343a40; }
        .badge-status-grace { background-color: #fd7e14; }
        .badge-status-cancelled { background-color: #dc3545; }
        .badge-status-pending_renewal { background-color: #0dcaf0; color: #212529; }
        // شارات M5 — الفواتير والمدفوعات
        .badge-status-issued { background-color: #0d6efd; }
        .badge-status-partially_paid { background-color: #fd7e14; }
        .badge-status-paid { background-color: #198754; }
        .badge-status-void { background-color: #343a40; }
        .badge-status-pending { background-color: #ffc107; color: #212529; }
        .badge-status-confirmed { background-color: #198754; }
        .badge-status-failed { background-color: #dc3545; }
        .badge-status-reversed { background-color: #343a40; }
        // شارات M6 — حالة الاتصال وأوامر Connector
        .badge-connection-online { background-color: #198754; }
        .badge-connection-offline { background-color: #dc3545; }
        .badge-connection-never_connected { background-color: #6c757d; }
        .badge-command-pending { background-color: #ffc107; color: #212529; }
        .badge-command-delivered { background-color: #0dcaf0; color: #212529; }
        .badge-command-succeeded { background-color: #198754; }
        .badge-command-failed { background-color: #dc3545; }
        .badge-command-expired { background-color: #343a40; }
        code.small-code { font-size: .8em; word-break: break-all; }
    </style>
</head>
<body>
<div class="d-flex">
    <aside class="sidebar bg-dark d-none d-md-flex flex-column flex-shrink-0 p-3">
        <a href="{{ route('dashboard') }}" class="text-white text-decoration-none fs-5 fw-bold mb-4 d-block">
            {{ __('common.app_name') }}
        </a>
        <ul class="nav nav-pills flex-column gap-1 mb-auto">
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">{{ __('iam.nav.dashboard') }}</a></li>
            @can('customers.view')
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('customers.*') ? 'active' : '' }}" href="{{ route('customers.index') }}">{{ __('customers.nav.customers') }}</a></li>
            @endcan
            @can('products.view')
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('products.*') ? 'active' : '' }}" href="{{ route('products.index') }}">{{ __('products.nav.products') }}</a></li>
            @endcan
            @can('installations.view')
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('installations.*') ? 'active' : '' }}" href="{{ route('installations.index') }}">{{ __('installations.nav.installations') }}</a></li>
            @endcan
            @can('monitoring.view')
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('monitoring.*') ? 'active' : '' }}" href="{{ route('monitoring.index') }}">{{ __('connector.monitoring_title') }}</a></li>
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('alerts.*') ? 'active' : '' }}" href="{{ route('alerts.index') }}">{{ __('monitoring.alerts_title') }}</a></li>
            @endcan
            @can('devices.view')
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('devices.*') ? 'active' : '' }}" href="{{ route('devices.index') }}">{{ __('devices.nav.devices') }}</a></li>
            @endcan
            @canany(['support.view', 'support.request'])
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('support.sessions.*') ? 'active' : '' }}" href="{{ route('support.sessions.index') }}">{{ __('support.nav.sessions') }}</a></li>
            @endcanany
            @can('support.authorizations.manage')
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('support.authorizations.*') ? 'active' : '' }}" href="{{ route('support.authorizations.index') }}">{{ __('support.nav.authorizations') }}</a></li>
            @endcan
            @can('licenses.view')
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('licenses.*') ? 'active' : '' }}" href="{{ route('licenses.index') }}">{{ __('licensing.nav.licenses') }}</a></li>
            @endcan
            @can('subscriptions.view')
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('subscriptions.*') ? 'active' : '' }}" href="{{ route('subscriptions.index') }}">{{ __('licensing.nav.subscriptions') }}</a></li>
            @endcan
            @canany(['billing.plans.view', 'billing.invoices.view', 'billing.payments.view', 'billing.reports.view'])
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('billing.plans.*') ? 'active' : '' }}" href="{{ route('billing.plans.index') }}">{{ __('billing.nav.plans') }}</a></li>
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('billing.invoices.*') ? 'active' : '' }}" href="{{ route('billing.invoices.index') }}">{{ __('billing.nav.invoices') }}</a></li>
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('billing.payments.*') ? 'active' : '' }}" href="{{ route('billing.payments.index') }}">{{ __('billing.nav.payments') }}</a></li>
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('billing.reports.*') ? 'active' : '' }}" href="{{ route('billing.reports.index') }}">{{ __('billing.nav.reports') }}</a></li>
            @endcanany
            @can('releases.view')
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('releases.*') ? 'active' : '' }}" href="{{ route('releases.index') }}">{{ __('releases.nav.releases') }}</a></li>
            @endcan
            @can('releases.view')
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('updates.*') ? 'active' : '' }}" href="{{ route('updates.index') }}">{{ __('releases.nav_updates') }}</a></li>
            @endcan
            @can('users.view')
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('users.*') ? 'active' : '' }}" href="{{ route('users.index') }}">{{ __('iam.nav.users') }}</a></li>
            @endcan
            @can('roles.view')
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('roles.index') ? 'active' : '' }}" href="{{ route('roles.index') }}">{{ __('iam.nav.roles') }}</a></li>
            @endcan
            @can('audit.view')
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('audit.*') ? 'active' : '' }}" href="{{ route('audit.index') }}">{{ __('iam.nav.audit') }}</a></li>
            @endcan
            @can('settings.view')
            <li class="nav-item"><a class="nav-link {{ request()->routeIs('settings.edit') ? 'active' : '' }}" href="{{ route('settings.edit') }}">{{ __('iam.nav.settings') }}</a></li>
            @endcan
        </ul>
        <div class="text-white-50 small">
            {{ auth()->user()?->name }}<br>
            {{ auth()->user()?->email }}
        </div>
    </aside>

    <main class="flex-grow-1 p-3 p-md-4" style="min-width: 0;">
        @if (session('status'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                {{ session('status') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="إغلاق"></button>
            </div>
        @endif

        @if (session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="إغلاق"></button>
            </div>
        @endif

        @yield('content')
    </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
</body>
</html>
