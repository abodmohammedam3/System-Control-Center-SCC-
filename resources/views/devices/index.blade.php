@extends('layouts.admin')

@section('title', __('devices.title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-0">{{ __('devices.title') }}</h1>
            <p class="text-muted small mb-0">{{ __('devices.subtitle') }}</p>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card shadow-sm h-100 border-start border-success border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('devices.status_active') }}</div>
                    <div class="fs-3 fw-bold text-success">{{ $counts['active'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm h-100 border-start border-secondary border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('devices.status_unregistered') }}</div>
                    <div class="fs-3 fw-bold text-secondary">{{ $counts['unregistered'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm h-100 border-start border-danger border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('devices.status_blocked') }}</div>
                    <div class="fs-3 fw-bold text-danger">{{ $counts['blocked'] }}</div>
                </div>
            </div>
        </div>
    </div>

    <form method="GET" action="{{ route('devices.index') }}" class="row g-2 mb-3 align-items-end">
        <div class="col-md-2">
            <label class="form-label small text-muted">{{ __('devices.filter_type') }}</label>
            <select name="type" class="form-select">
                <option value="">{{ __('devices.filter_all_types') }}</option>
                @foreach (\App\Modules\Devices\Models\Device::TYPES as $type)
                    <option value="{{ $type }}" @selected($typeFilter === $type)>{{ __('devices.type_'.$type) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small text-muted">{{ __('devices.filter_status') }}</label>
            <select name="status" class="form-select">
                <option value="">{{ __('installations.all') }}</option>
                @foreach (\App\Modules\Devices\Models\Device::STATUSES as $status)
                    <option value="{{ $status }}" @selected($statusFilter === $status)>{{ __('devices.status_'.$status) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small text-muted">{{ __('devices.filter_app_version') }}</label>
            <input type="text" name="app_version" value="{{ $appVersionFilter }}" class="form-control">
        </div>
        <div class="col-md-2">
            <label class="form-label small text-muted">{{ __('devices.filter_last_seen') }}</label>
            <select name="last_seen" class="form-select">
                <option value="">{{ __('installations.all') }}</option>
                <option value="1" @selected($lastSeenFilter === '1')>{{ __('devices.last_seen_1') }}</option>
                <option value="7" @selected($lastSeenFilter === '7')>{{ __('devices.last_seen_7') }}</option>
                <option value="30" @selected($lastSeenFilter === '30')>{{ __('devices.last_seen_30') }}</option>
                <option value="stale" @selected($lastSeenFilter === 'stale')>{{ __('devices.last_seen_stale') }}</option>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small text-muted">{{ __('devices.filter_installation') }}</label>
            <input type="text" name="installation" value="{{ $installationFilter }}" class="form-control" placeholder="01HXX...">
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-outline-primary w-100">{{ __('devices.filter_apply') }}</button>
        </div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ __('devices.device_uid') }}</th>
                        <th>{{ __('devices.installation') }}</th>
                        <th>{{ __('devices.type') }}</th>
                        <th>{{ __('devices.os') }}</th>
                        <th>{{ __('devices.app_version') }}</th>
                        <th>{{ __('devices.status') }}</th>
                        <th>{{ __('devices.last_seen') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($devices as $device)
                        <tr>
                            <td>
                                <a href="{{ route('devices.show', $device) }}" class="fw-semibold text-decoration-none"><code class="small-code">{{ $device->device_uid }}</code></a>
                                @if ($device->status === 'blocked')
                                    <div class="small text-danger">{{ \Illuminate\Support\Str::limit($device->block_reason ?? '', 60) }}</div>
                                @endif
                            </td>
                            <td>
                                <a href="{{ route('monitoring.show', $device->installation) }}" class="text-decoration-none">{{ $device->installation?->name ?? '—' }}</a>
                                <div class="small text-muted">{{ $device->installation?->customer?->name ?? '—' }} · {{ $device->installation?->product?->name ?? '—' }}</div>
                            </td>
                            <td><span class="badge bg-info-subtle text-info border">{{ __('devices.type_'.$device->type) }}</span></td>
                            <td class="small">{{ trim(($device->os_name ?? '').' '.($device->os_version ?? '')) ?: '—' }}</td>
                            <td>{{ $device->app_version ?? '—' }}</td>
                            <td>
                                <span class="badge @if($device->status === 'active') bg-success @elseif($device->status === 'blocked') bg-danger @else bg-secondary @endif">
                                    {{ __('devices.status_'.$device->status) }}
                                </span>
                            </td>
                            <td class="small">{{ \App\Support\Display::datetime($device->last_seen_at) ?? '—' }}</td>
                            <td class="text-end">
                                <a href="{{ route('devices.show', $device) }}" class="btn btn-sm btn-outline-secondary">{{ __('devices.details_title') }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">{{ __('devices.none') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $devices->links() }}</div>
@endsection
