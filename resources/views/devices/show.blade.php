@extends('layouts.admin')

@section('title', __('devices.title').': '.$device->device_uid)

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-1"><code class="small-code">{{ $device->device_uid }}</code></h1>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge @if($device->status === 'active') bg-success @elseif($device->status === 'blocked') bg-danger @else bg-secondary @endif">
                    {{ __('devices.status_'.$device->status) }}
                </span>
                <span class="badge bg-info-subtle text-info border">{{ __('devices.type_'.$device->type) }}</span>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('devices.index') }}" class="btn btn-outline-secondary">{{ __('devices.title') }}</a>
            @can('devices.unregister')
                @if ($device->status === 'active')
                    <form method="POST" action="{{ route('devices.unregister', $device) }}" onsubmit="return confirm('{{ __('common.confirm') }}؟')">
                        @csrf
                        <input type="hidden" name="note" value="">
                        <button type="submit" class="btn btn-outline-warning">{{ __('devices.unregister') }}</button>
                    </form>
                @endif
            @endcan
            @can('devices.block')
                @if ($device->status === 'active')
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modal-block">{{ __('devices.block') }}</button>
                @endif
            @endcan
            @can('devices.unblock')
                @if ($device->status === 'blocked')
                    <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#modal-unblock">{{ __('devices.unblock') }}</button>
                @endif
            @endcan
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-md-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('devices.first_seen') }}</div>
                <div class="fw-semibold">{{ \App\Support\Display::datetime($device->first_seen_at) ?? '—' }}</div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('devices.last_seen') }}</div>
                <div class="fw-semibold">{{ \App\Support\Display::datetime($device->last_seen_at) ?? '—' }}</div>
                <div class="text-muted small">{{ __('devices.os') }}: {{ trim(($device->os_name ?? '').' '.($device->os_version ?? '')) ?: '—' }}</div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('devices.app_version') }}</div>
                <div class="fw-semibold">{{ $device->app_version ?? '—' }}</div>
                <div class="text-muted small">{{ __('devices.app_user_ref') }}: {{ $device->app_user_ref ?? '—' }}</div>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="text-muted small">{{ __('devices.blocked_at') }}</div>
                <div class="fw-semibold">{{ \App\Support\Display::datetime($device->blocked_at) ?? '—' }}</div>
                @if ($device->block_reason)
                    <div class="text-muted small">{{ __('devices.block_reason') }}: {{ $device->block_reason }}</div>
                @endif
            </div></div>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="text-muted small">{{ __('devices.installation') }}</div>
                    @if ($device->installation)
                        <a href="{{ route('monitoring.show', $device->installation) }}" class="fw-semibold text-decoration-none">{{ $device->installation->name }}</a>
                        <div><code class="small-code">{{ $device->installation->uid }}</code></div>
                        <div class="small text-muted">{{ __('devices.customer') }}: {{ $device->installation->customer?->name ?? '—' }} · {{ __('devices.product') }}: {{ $device->installation->product?->name ?? '—' }}</div>
                    @else
                        —
                    @endif
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">{{ __('devices.active_devices') }}</div>
                    <div class="fs-4 fw-bold">{{ $activeDevicesCount }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white fw-semibold">{{ __('devices.operations_log') }}</div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ __('devices.operations_when') }}</th>
                        <th>{{ __('devices.operations_action') }}</th>
                        <th>{{ __('devices.operations_actor') }}</th>
                        <th>{{ __('devices.operations_context') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($operations as $operation)
                        <tr>
                            <td class="small text-nowrap">{{ \App\Support\Display::datetime($operation->occurred_at) }}</td>
                            <td><span class="badge bg-dark-subtle text-dark border">{{ $operation->action }}</span></td>
                            <td class="small">
                                @if ($operation->actor_type === 'user')
                                    {{ __('devices.actor_user') }} #{{ $operation->actor_id }}
                                @elseif ($operation->actor_type === 'connector')
                                    {{ __('devices.actor_connector') }}
                                @else
                                    {{ __('devices.actor_system') }}
                                @endif
                            </td>
                            <td class="small text-muted">
                                {{ \Illuminate\Support\Str::limit((string) json_encode($operation->context ?? [], JSON_UNESCAPED_UNICODE), 120) }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">{{ __('devices.no_operations') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @can('devices.block')
        <div class="modal fade" id="modal-block" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form method="POST" action="{{ route('devices.block', $device) }}">
                        @csrf
                        <div class="modal-header"><h5 class="modal-title">{{ __('devices.block') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                        <div class="modal-body">
                            <div class="alert alert-danger small">
                                {{ __('devices.reason_required_hint') }}
                                {{ __('devices.unregister_note_hint') }}
                            </div>
                            <label class="form-label">{{ __('devices.reason') }} *</label>
                            <textarea name="reason" rows="3" class="form-control" required minlength="3"></textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('common.cancel') }}</button>
                            <button type="submit" class="btn btn-danger">{{ __('devices.block') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endcan

    @can('devices.unblock')
        <div class="modal fade" id="modal-unblock" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form method="POST" action="{{ route('devices.unblock', $device) }}">
                        @csrf
                        <div class="modal-header"><h5 class="modal-title">{{ __('devices.unblock') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                        <div class="modal-body">
                            <div class="alert alert-warning small">{{ __('devices.reason_required_hint') }}</div>
                            <label class="form-label">{{ __('devices.reason') }} *</label>
                            <textarea name="reason" rows="3" class="form-control" required minlength="3"></textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('common.cancel') }}</button>
                            <button type="submit" class="btn btn-success">{{ __('devices.unblock') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endcan
@endsection
