@extends('layouts.admin')

@section('title', __('installations.details').': '.$installation->name)

@section('content')
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-1">{{ $installation->name }}</h1>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge badge-status-{{ $installation->status }}">{{ __('installations.'.$installation->status) }}</span>
                <span class="badge badge-connection-{{ $installation->connection_status }}">{{ __('connector.connection_'.$installation->connection_status) }}</span>
                <code class="small-code">{{ __('installations.uid') }}: {{ $installation->uid }}</code>
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('installations.update')
                <a href="{{ route('installations.edit', $installation) }}" class="btn btn-outline-secondary">{{ __('installations.edit') }}</a>
            @endcan
            @can('installations.archive')
                @if (in_array('active', \App\Modules\Installations\Models\Installation::TRANSITIONS[$installation->status], true))
                    <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#status-modal-active">
                        {{ $installation->status === 'pending_activation' || $installation->status === 'expired' ? __('installations.activate') : __('installations.resume') }}
                    </button>
                @endif
                @if (in_array('suspended', \App\Modules\Installations\Models\Installation::TRANSITIONS[$installation->status], true))
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#status-modal-suspended">
                        {{ __('installations.suspend') }}
                    </button>
                @endif
                @if (in_array('maintenance', \App\Modules\Installations\Models\Installation::TRANSITIONS[$installation->status], true))
                    <button type="button" class="btn btn-outline-warning" data-bs-toggle="modal" data-bs-target="#status-modal-maintenance">
                        {{ __('installations.maintain') }}
                    </button>
                @endif
                @if (in_array('archived', \App\Modules\Installations\Models\Installation::TRANSITIONS[$installation->status], true))
                    <button type="button" class="btn btn-outline-dark" data-bs-toggle="modal" data-bs-target="#status-modal-archived">
                        {{ __('installations.archive') }}
                    </button>
                @endif
            @endcan
        </div>
    </div>

    {{-- السر يعرض مرة واحدة فقط عبر الجلسة (flash) --}}
    @if (session('secret_once'))
        <div class="alert alert-warning border-warning">
            <h5 class="alert-heading">{{ __('installations.secret_once_title') }}</h5>
            <p class="mb-1"><strong>{{ __('installations.key_id') }}:</strong> <code class="small-code">{{ session('secret_key_id') }}</code></p>
            <p class="mb-1"><strong>{{ __('installations.credential') }}:</strong> <code class="small-code fs-6">{{ session('secret_once') }}</code></p>
            <p class="mb-0 small">{{ __('installations.secret_once_hint') }}</p>
        </div>
    @endif

    @if ($installation->status === 'pending_activation')
        <div class="card shadow-sm mb-3 border-primary">
            <div class="card-body">
                <h6 class="card-title mb-2">{{ __('installations.next_steps') }}</h6>
                <p class="mb-1 small">{{ __('installations.step_credential') }}</p>
                <p class="mb-1 small">{{ __('installations.step_deployments') }}</p>
                <p class="mb-0 small">{{ __('installations.step_activate') }}</p>
            </div>
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('installations.details') }}</div>
                <ul class="list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('installations.customer') }}</span><span>{{ $installation->customer->name }} <span class="badge badge-status-{{ $installation->customer->status }}">{{ __('customers.'.$installation->customer->status) }}</span></span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('installations.product') }}</span><span>{{ $installation->product->name }} ({{ $installation->product->code }})</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('installations.db_strategy') }}</span><span>{{ __('installations.db_strategy_'.$installation->db_strategy) }}</span></li>
                    @if ($installation->tenant_id)
                        <li class="list-group-item d-flex justify-content-between"><span>{{ __('installations.tenant_id') }}</span><code class="small-code">{{ $installation->tenant_id }}</code></li>
                    @endif
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('installations.heartbeat_interval_sec') }}</span><span>{{ $installation->heartbeat_interval_sec }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('installations.offline_after_missed') }}</span><span>{{ $installation->offline_after_missed }}</span></li>
                </ul>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('installations.status') }}</div>
                <ul class="list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('installations.created_at') }}</span><span>{{ \App\Support\Display::datetime($installation->created_at) }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('installations.activated_at') }}</span><span>{{ $installation->activated_at ? \App\Support\Display::datetime($installation->activated_at) : '—' }}</span></li>
                    @if ($installation->status === 'suspended')
                        <li class="list-group-item d-flex justify-content-between"><span>{{ __('installations.suspended_at') }}</span><span>{{ \App\Support\Display::datetime($installation->suspended_at) }}</span></li>
                        <li class="list-group-item"><span class="text-muted small">{{ __('installations.reason') }}:</span><br>{{ $installation->suspend_reason }}</li>
                    @endif
                    @if ($installation->status === 'maintenance')
                        <li class="list-group-item d-flex justify-content-between"><span>{{ __('installations.maintain') }}</span><span>{{ \App\Support\Display::datetime($installation->maintenance_started_at) }}</span></li>
                        @if ($installation->maintenance_until)
                            <li class="list-group-item d-flex justify-content-between"><span>{{ __('installations.maintenance_until') }}</span><span>{{ \App\Support\Display::datetime($installation->maintenance_until) }}</span></li>
                        @endif
                        <li class="list-group-item"><span class="text-muted small">{{ __('installations.reason') }}:</span><br>{{ $installation->maintenance_reason }}</li>
                    @endif
                    @if ($installation->notes)
                        <li class="list-group-item"><span class="text-muted small">{{ __('installations.notes') }}:</span><br>{{ $installation->notes }}</li>
                    @endif
                </ul>
            </div>
        </div>
    </div>

    {{-- نوافذ تغيير حالة التثبيت --}}
    @can('installations.archive')
        @foreach (['active', 'suspended', 'maintenance', 'archived'] as $targetStatus)
            @if (in_array($targetStatus, \App\Modules\Installations\Models\Installation::TRANSITIONS[$installation->status], true))
                <div class="modal fade" id="status-modal-{{ $targetStatus }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog">
                        <form class="modal-content" method="POST" action="{{ route('installations.status', $installation) }}">
                            @csrf
                            @method('PATCH')
                            <div class="modal-header">
                                <h5 class="modal-title">{{ __('installations.status_action') }} — {{ __('installations.'.$targetStatus) }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                            </div>
                            <div class="modal-body">
                                @if ($targetStatus === 'archived')
                                    <div class="alert alert-warning">{{ __('installations.archive_warning') }}</div>
                                @endif
                                @if ($targetStatus === 'suspended')
                                    <div class="alert alert-info">{{ __('installations.suspend_hint') }}</div>
                                @endif
                                <input type="hidden" name="status" value="{{ $targetStatus }}">
                                <label class="form-label">{{ __('installations.reason') }}</label>
                                <textarea name="reason" class="form-control" rows="2" required></textarea>
                                @if ($targetStatus === 'maintenance')
                                    <label class="form-label mt-3">{{ __('installations.maintenance_until') }}</label>
                                    <input type="datetime-local" name="maintenance_until" class="form-control">
                                @endif
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('installations.cancel') }}</button>
                                <button type="submit" class="btn btn-{{ $targetStatus === 'active' ? 'success' : ($targetStatus === 'suspended' ? 'danger' : ($targetStatus === 'maintenance' ? 'warning' : 'dark')) }}">{{ __('installations.save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        @endforeach
    @endcan

    {{-- الترخيص الحالي (M4) — ترخيص غير نهائي واحد لكل تثبيت --}}
    @php
        $currentLicense = \App\Modules\Licensing\Models\License::query()
            ->where('installation_id', $installation->id)
            ->whereIn('status', \App\Modules\Licensing\Models\License::NON_TERMINAL_STATUSES)
            ->latest('created_at')
            ->first();
    @endphp
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="fw-semibold">{{ __('licensing.title') }}</span>
            @can('licenses.issue')
                <a href="{{ route('licenses.create', $installation) }}" class="btn btn-sm btn-primary">{{ __('licensing.create') }}</a>
            @endcan
        </div>
        @if ($currentLicense)
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <tr class="align-middle">
                        <th class="ps-3">{{ __('licensing.status') }}</th>
                        <td><span class="badge badge-status-{{ $currentLicense->status }}">{{ __('licensing.status_'.$currentLicense->status) }}</span></td>
                        <th>{{ __('licensing.ends_at') }}</th>
                        <td class="small">{{ \App\Support\Display::datetime($currentLicense->ends_at) }}</td>
                        <th>{{ __('licensing.grace_period_days') }}</th>
                        <td>{{ $currentLicense->grace_period_days }}</td>
                        <th>{{ __('licensing.license_version') }}</th>
                        <td>v{{ $currentLicense->version }}</td>
                        <td class="pe-3 text-end"><a href="{{ route('licenses.show', $currentLicense) }}" class="btn btn-sm btn-outline-primary">{{ __('common.details') }}</a></td>
                    </tr>
                </table>
            </div>
        @else
            <div class="card-body text-muted">{{ __('licensing.no_licenses') }}</div>
        @endif
    </div>

    {{-- تجاوزات الميزات (M4، FR-FEAT-002) --}}
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold">{{ __('licensing.effective_features') }}</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0 align-middle">
                <thead>
                    <tr>
                        <th class="ps-3">{{ __('licensing.feature_key') }}</th>
                        <th>{{ __('licensing.feature_name') }}</th>
                        <th>{{ __('licensing.feature_source') }}</th>
                        <th>{{ __('licensing.status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($effectiveFeatures as $feature)
                        <tr>
                            <td class="ps-3"><code class="small-code">{{ $feature['key'] }}</code></td>
                            <td>{{ $feature['name'] }}</td>
                            <td>
                                @if ($feature['overridden'])
                                    <span class="badge bg-warning text-dark">{{ __('licensing.source_override') }}</span>
                                @else
                                    <span class="badge bg-light text-dark">{{ __('licensing.source_default') }}</span>
                                @endif
                            </td>
                            <td>
                                @if ($feature['enabled'])
                                    <span class="badge bg-success">{{ __('licensing.feature_on') }}</span>
                                @else
                                    <span class="badge bg-secondary">{{ __('licensing.feature_off') }}</span>
                                @endif
                            </td>
                            <td class="pe-3 text-end">
                                @can('installations.features')
                                    <form method="POST" action="{{ route('installations.features.override', $installation) }}" class="d-inline">
                                        @csrf
                                        <input type="hidden" name="product_feature_id" value="{{ $feature['id'] }}">
                                        <input type="hidden" name="enabled" value="{{ $feature['enabled'] ? '0' : '1' }}">
                                        <button type="submit" class="btn btn-sm btn-outline-{{ $feature['enabled'] ? 'secondary' : 'success' }}">
                                            {{ $feature['enabled'] ? __('licensing.disable') : __('licensing.enable') }}
                                        </button>
                                    </form>
                                    @if ($feature['overridden'])
                                        <form method="POST" action="{{ route('installations.features.clear', $installation) }}" class="d-inline">
                                            @csrf
                                            <input type="hidden" name="product_feature_id" value="{{ $feature['id'] }}">
                                            <button type="submit" class="btn btn-sm btn-outline-dark">{{ __('licensing.clear_override') }}</button>
                                        </form>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-muted ps-3">لا ميزات معرّفة لمنتج هذا التثبيت</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white text-muted small">
            التجاوز ينعكس في لقطة الميزات داخل الترخيص الموقّع التالي (تفعيل/تجديد/تمديد/استئناف).
        </div>
    </div>

    {{-- الاعتمادات --}}
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="fw-semibold">{{ __('installations.credentials') }}</span>
            @can('credentials.create')
                <a href="{{ route('installations.credentials.create', $installation) }}" class="btn btn-sm btn-primary">{{ __('installations.add_credential') }}</a>
            @endcan
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ __('installations.key_id') }}</th>
                        <th>{{ __('installations.credential_status') }}</th>
                        <th>{{ __('installations.usable_badge') }}</th>
                        <th>{{ __('installations.expires_at') }}</th>
                        <th>{{ __('installations.last_used_at') }}</th>
                        <th>{{ __('installations.rotated_at') }}</th>
                        <th>{{ __('installations.revoked_at') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($installation->credentials as $credential)
                        <tr>
                            <td><code class="small-code">{{ $credential->key_id }}</code></td>
                            <td><span class="badge badge-status-{{ $credential->status }}">{{ __('installations.'.$credential->status) }}</span></td>
                            <td>
                                @if ($credential->isUsable())
                                    <span class="badge bg-success">{{ __('installations.usable_badge') }}</span>
                                @else
                                    <span class="badge bg-secondary">{{ __('installations.not_usable_badge') }}</span>
                                @endif
                            </td>
                            <td>{{ $credential->expires_at ? \App\Support\Display::datetime($credential->expires_at) : '—' }}</td>
                            <td>{{ $credential->last_used_at ? \App\Support\Display::datetime($credential->last_used_at) : '—' }}</td>
                            <td>{{ $credential->rotated_at ? \App\Support\Display::datetime($credential->rotated_at) : '—' }}</td>
                            <td>{{ $credential->revoked_at ? \App\Support\Display::datetime($credential->revoked_at) : '—' }}</td>
                            <td class="text-end">
                                @if ($credential->status !== 'revoked')
                                    @can('credentials.create')
                                        <button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#rotate-modal-{{ $credential->id }}">{{ __('installations.rotate') }}</button>
                                    @endcan
                                    @can('credentials.revoke')
                                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#revoke-modal-{{ $credential->id }}">{{ __('installations.revoke') }}</button>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">{{ __('installations.empty_credentials') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- نوافذ التدوير والإلغاء --}}
    @foreach ($installation->credentials as $credential)
        @if ($credential->status !== 'revoked')
            @can('credentials.create')
                <div class="modal fade" id="rotate-modal-{{ $credential->id }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog">
                        <form class="modal-content" method="POST" action="{{ route('installations.credentials.rotate', [$installation, $credential]) }}">
                            @csrf
                            <div class="modal-header">
                                <h5 class="modal-title">{{ __('installations.rotate') }} — {{ $credential->key_id }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                            </div>
                            <div class="modal-body">
                                <div class="alert alert-warning">{{ __('installations.rotate_warning') }}</div>
                                <label class="form-label">{{ __('installations.reason') }}</label>
                                <textarea name="reason" class="form-control" rows="2" required></textarea>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('installations.cancel') }}</button>
                                <button type="submit" class="btn btn-warning">{{ __('installations.rotate') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endcan
            @can('credentials.revoke')
                <div class="modal fade" id="revoke-modal-{{ $credential->id }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog">
                        <form class="modal-content" method="POST" action="{{ route('installations.credentials.revoke', [$installation, $credential]) }}">
                            @csrf
                            <div class="modal-header">
                                <h5 class="modal-title">{{ __('installations.revoke') }} — {{ $credential->key_id }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                            </div>
                            <div class="modal-body">
                                <div class="alert alert-danger">{{ __('installations.revoke_warning') }}</div>
                                <label class="form-label">{{ __('installations.reason') }}</label>
                                <textarea name="reason" class="form-control" rows="2" required></textarea>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('installations.cancel') }}</button>
                                <button type="submit" class="btn btn-danger">{{ __('installations.revoke') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endcan
        @endif
    @endforeach

    {{-- عمليات النشر --}}
    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="fw-semibold">{{ __('installations.deployments') }}</span>
            @can('deployments.create')
                <a href="{{ route('installations.deployments.create', $installation) }}" class="btn btn-sm btn-primary">{{ __('installations.add_deployment') }}</a>
            @endcan
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ __('installations.component') }}</th>
                        <th>{{ __('installations.hosting_type') }}</th>
                        <th>{{ __('installations.isolation') }}</th>
                        <th>{{ __('installations.base_url') }}</th>
                        <th>{{ __('installations.version') }}</th>
                        <th>{{ __('installations.status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($installation->deployments as $deployment)
                        <tr>
                            <td>{{ $deployment->component?->name ?? '—' }}</td>
                            <td>{{ __('installations.hosting_'.$deployment->hosting_type) }}</td>
                            <td>{{ __('installations.isolation_'.$deployment->isolation) }}</td>
                            <td><code class="small-code">{{ $deployment->base_url ?? '—' }}</code></td>
                            <td>{{ $deployment->version ?? '—' }}</td>
                            <td><span class="badge badge-status-{{ $deployment->status }}">{{ __('installations.'.$deployment->status) }}</span></td>
                            <td class="text-end">
                                @can('deployments.update')
                                    @unless ($deployment->status === 'decommissioned')
                                        <a href="{{ route('installations.deployments.edit', [$installation, $deployment]) }}" class="btn btn-sm btn-outline-secondary">{{ __('installations.edit') }}</a>
                                    @endunless
                                @endcan
                                @can('deployments.archive')
                                    @unless ($deployment->status === 'decommissioned')
                                        @foreach (['deployed', 'degraded', 'offline', 'decommissioned'] as $depStatus)
                                            @if (in_array($depStatus, \App\Modules\Installations\Models\Deployment::TRANSITIONS[$deployment->status], true))
                                                <button type="button" class="btn btn-sm btn-outline-{{ $depStatus === 'deployed' ? 'success' : ($depStatus === 'decommissioned' ? 'dark' : 'warning') }}" data-bs-toggle="modal" data-bs-target="#dep-modal-{{ $deployment->id }}-{{ $depStatus }}">
                                                    {{ __('installations.'.$depStatus) }}
                                                </button>
                                            @endif
                                        @endforeach
                                    @endunless
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">{{ __('installations.empty_deployments') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- نوافذ حالة النشر --}}
    @can('deployments.archive')
        @foreach ($installation->deployments as $deployment)
            @unless ($deployment->status === 'decommissioned')
                @foreach (['deployed', 'degraded', 'offline', 'decommissioned'] as $depStatus)
                    @if (in_array($depStatus, \App\Modules\Installations\Models\Deployment::TRANSITIONS[$deployment->status], true))
                        <div class="modal fade" id="dep-modal-{{ $deployment->id }}-{{ $depStatus }}" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog">
                                <form class="modal-content" method="POST" action="{{ route('installations.deployments.status', [$installation, $deployment]) }}">
                                    @csrf
                                    @method('PATCH')
                                    <div class="modal-header">
                                        <h5 class="modal-title">{{ $deployment->component?->name }} — {{ __('installations.'.$depStatus) }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                                    </div>
                                    <div class="modal-body">
                                        <input type="hidden" name="status" value="{{ $depStatus }}">
                                        <label class="form-label">{{ __('installations.reason') }}</label>
                                        <textarea name="reason" class="form-control" rows="2" required></textarea>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('installations.cancel') }}</button>
                                        <button type="submit" class="btn btn-{{ $depStatus === 'deployed' ? 'success' : ($depStatus === 'decommissioned' ? 'dark' : 'warning') }}">{{ __('installations.save') }}</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    @endif
                @endforeach
            @endunless
        @endforeach
    @endcan
@endsection
