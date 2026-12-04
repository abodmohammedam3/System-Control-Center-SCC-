@extends('layouts.admin')

@section('title', __('support.title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-0">{{ __('support.title') }}</h1>
            <p class="text-muted small mb-0">{{ __('support.subtitle') }}</p>
        </div>
        @can('support.request')
            <a href="{{ route('support.sessions.create') }}" class="btn btn-primary">{{ __('support.new_session') }}</a>
        @endcan
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card shadow-sm h-100 border-start border-success border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('support.count_active') }}</div>
                    <div class="fs-3 fw-bold text-success">{{ $counts['active'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm h-100 border-start border-warning border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('support.count_awaiting') }}</div>
                    <div class="fs-3 fw-bold text-warning">{{ $counts['awaiting_approval'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm h-100 border-start border-primary border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('support.count_today') }}</div>
                    <div class="fs-3 fw-bold">{{ $counts['today'] }}</div>
                </div>
            </div>
        </div>
    </div>

    <form method="GET" action="{{ route('support.sessions.index') }}" class="row g-2 mb-3 align-items-end">
        <div class="col-md-3">
            <label class="form-label small text-muted">{{ __('support.filter_status') }}</label>
            <select name="status" class="form-select">
                <option value="">{{ __('common.all') }}</option>
                @foreach (\App\Modules\Support\Models\SupportSession::STATUSES as $status)
                    <option value="{{ $status }}" @selected($statusFilter === $status)>{{ __('support.status_'.$status) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small text-muted">{{ __('support.filter_installation') }}</label>
            <input type="text" name="installation" value="{{ $installationFilter }}" class="form-control" placeholder="01HXX...">
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-outline-secondary w-100">{{ __('support.filter_apply') }}</button>
        </div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>{{ __('support.installation') }}</th>
                        <th>{{ __('support.customer') }}</th>
                        <th>{{ __('support.agent') }}</th>
                        <th>{{ __('support.scopes') }}</th>
                        <th>{{ __('support.duration') }}</th>
                        <th>{{ __('support.status') }}</th>
                        <th>{{ __('support.created_at') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sessions as $session)
                        <tr>
                            <td>
                                <a href="{{ route('support.sessions.show', $session) }}" class="fw-semibold text-decoration-none">
                                    {{ $session->installation?->name }}
                                </a>
                                <div class="small text-muted">{{ $session->installation?->uid }}</div>
                            </td>
                            <td>{{ $session->installation?->customer?->name }}</td>
                            <td>{{ $session->agent?->name }}</td>
                            <td>
                                @foreach (array_slice($session->scopes ?? [], 0, 2) as $scope)
                                    <span class="badge bg-info-subtle text-info border">{{ __('support.scope_'.$scope) }}</span>
                                @endforeach
                                @if (count($session->scopes ?? []) > 2)
                                    <span class="badge bg-secondary">+{{ count($session->scopes) - 2 }}</span>
                                @endif
                            </td>
                            <td>{{ __('support.duration_min', ['min' => $session->requested_duration_min]) }}</td>
                            <td>
                                <span class="badge @if(in_array($session->status, ['ended', 'rejected', 'expired', 'cancelled', 'terminated'])) bg-secondary @elseif($session->status === 'active') bg-success @elseif($session->status === 'awaiting_approval') bg-warning text-dark @elseif($session->status === 'approved') bg-info @else bg-primary @endif">
                                    {{ __('support.status_'.$session->status) }}
                                </span>
                            </td>
                            <td class="small text-nowrap">{{ \App\Support\Display::datetime($session->created_at) }}</td>
                            <td>
                                <a href="{{ route('support.sessions.show', $session) }}" class="btn btn-sm btn-outline-secondary">{{ __('common.details') }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">—</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $sessions->links() }}</div>
@endsection
