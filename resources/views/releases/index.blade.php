@extends('layouts.admin')

@section('title', __('releases.title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-0">{{ __('releases.title') }}</h1>
            <p class="text-muted small mb-0">{{ __('releases.subtitle') }}</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('updates.index') }}" class="btn btn-outline-secondary">{{ __('releases.nav_updates') }}</a>
            @can('releases.create')
                <a href="{{ route('releases.create') }}" class="btn btn-primary">{{ __('releases.create') }}</a>
            @endcan
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card shadow-sm h-100 border-start border-secondary border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('releases.status_draft') }}</div>
                    <div class="fs-3 fw-bold">{{ $counts['draft'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm h-100 border-start border-success border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('releases.status_released') }}</div>
                    <div class="fs-3 fw-bold text-success">{{ $counts['released'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm h-100 border-start border-danger border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('releases.status_withdrawn') }}</div>
                    <div class="fs-3 fw-bold text-danger">{{ $counts['withdrawn'] }}</div>
                </div>
            </div>
        </div>
    </div>

    <form method="GET" action="{{ route('releases.index') }}" class="row g-2 mb-3 align-items-end">
        <div class="col-md-3">
            <label class="form-label small text-muted">{{ __('releases.filters.status') }}</label>
            <select name="status" class="form-select">
                <option value="">{{ __('releases.filters.all') }}</option>
                @foreach (\App\Modules\Releases\Models\Release::STATUSES as $status)
                    <option value="{{ $status }}" @selected($statusFilter === $status)>{{ __('releases.status_'.$status) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small text-muted">{{ __('releases.filters.channel') }}</label>
            <select name="channel" class="form-select">
                <option value="">{{ __('releases.filters.all') }}</option>
                @foreach (\App\Modules\Releases\Models\Release::CHANNELS as $channel)
                    <option value="{{ $channel }}" @selected($channelFilter === $channel)>{{ __('releases.channel_'.$channel) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small text-muted">{{ __('releases.filters.product') }}</label>
            <select name="product" class="form-select">
                <option value="">{{ __('releases.filters.all') }}</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected($productFilter === $product->id)>{{ $product->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-outline-secondary w-100">{{ __('releases.filters.apply') }}</button>
        </div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>{{ __('releases.fields.version') }}</th>
                        <th>{{ __('releases.fields.product') }} / {{ __('releases.fields.component') }}</th>
                        <th>{{ __('releases.fields.channel') }}</th>
                        <th>{{ __('releases.fields.status') }}</th>
                        <th>{{ __('releases.fields.is_mandatory') }}</th>
                        <th>{{ __('releases.fields.released_at') }}</th>
                        <th>{{ __('releases.approvals_count') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($releases as $release)
                        <tr>
                            <td>
                                <a href="{{ route('releases.show', $release) }}" class="fw-bold text-decoration-none">{{ $release->version }}</a>
                            </td>
                            <td>
                                <div>{{ $release->product?->name }}</div>
                                <div class="small text-muted">{{ $release->component?->name }}</div>
                            </td>
                            <td><span class="badge {{ $release->channel === 'stable' ? 'bg-success-subtle text-success border' : 'bg-warning-subtle text-warning-emphasis border' }}">{{ __('releases.channel_'.$release->channel) }}</span></td>
                            <td>
                                <span class="badge @if($release->status === 'released') bg-success @elseif($release->status === 'withdrawn') bg-danger @else bg-secondary @endif">{{ __('releases.status_'.$release->status) }}</span>
                            </td>
                            <td>
                                @if ($release->isEffectivelyMandatory())
                                    <span class="badge bg-danger-subtle text-danger border">{{ __('releases.fields.is_mandatory') }}</span>
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                            <td class="small text-muted">{{ \App\Support\Display::datetime($release->released_at) ?? '—' }}</td>
                            <td>{{ $release->approvals_count }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">—</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white">{{ $releases->links() }}</div>
    </div>
@endsection
