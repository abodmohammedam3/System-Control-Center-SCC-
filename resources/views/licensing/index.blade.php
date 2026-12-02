@extends('layouts.admin')

@section('title', __('licensing.title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-1">{{ __('licensing.title') }}</h1>
            <p class="text-muted small mb-0">{{ __('licensing.subtitle') }}</p>
        </div>
    </div>

    <form method="GET" action="{{ route('licenses.index') }}" class="row g-2 mb-3">
        <div class="col-md-4 col-lg-3">
            <select name="status" class="form-select">
                <option value="">{{ __('common.all') }}</option>
                @foreach (\App\Modules\Licensing\Models\License::STATUSES as $s)
                    <option value="{{ $s }}" @selected($filterStatus === $s)>{{ __('licensing.status_'.$s) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-secondary">{{ __('common.filter') }}</button>
        </div>
    </form>

    @if ($licenses->isEmpty())
        <div class="card shadow-sm"><div class="card-body text-muted">{{ __('licensing.no_licenses') }}</div></div>
    @else
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>{{ __('licensing.installation') }}</th>
                            <th>{{ __('licensing.status') }}</th>
                            <th>{{ __('licensing.starts_at') }}</th>
                            <th>{{ __('licensing.ends_at') }}</th>
                            <th>{{ __('licensing.grace_period_days') }}</th>
                            <th>{{ __('licensing.license_version') }}</th>
                            <th>{{ __('licensing.kid') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($licenses as $license)
                            <tr>
                                <td>
                                    <a href="{{ route('installations.show', $license->installation) }}" class="text-decoration-none fw-semibold">{{ $license->installation->name }}</a>
                                    <div class="text-muted small">{{ $license->installation->customer->name }} / {{ $license->installation->product->code }}</div>
                                </td>
                                <td><span class="badge badge-status-{{ $license->status }}">{{ __('licensing.status_'.$license->status) }}</span></td>
                                <td class="small">{{ \App\Support\Display::datetime($license->starts_at) }}</td>
                                <td class="small">{{ \App\Support\Display::datetime($license->ends_at) }}</td>
                                <td>{{ $license->grace_period_days }}</td>
                                <td>v{{ $license->version }}</td>
                                <td><code class="small-code">{{ $license->last_issued_token_kid ?? '—' }}</code></td>
                                <td><a href="{{ route('licenses.show', $license) }}" class="btn btn-sm btn-outline-primary">{{ __('common.details') }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $licenses->links() }}</div>
    @endif
@endsection
