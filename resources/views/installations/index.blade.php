@extends('layouts.admin')

@section('title', __('installations.title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h1 class="h4 mb-0">{{ __('installations.title') }}</h1>
        @can('installations.create')
            <a href="{{ route('installations.create') }}" class="btn btn-primary">{{ __('installations.add') }}</a>
        @endcan
    </div>

    <form method="GET" action="{{ route('installations.index') }}" class="row g-2 mb-3">
        <div class="col-md-6 col-lg-4">
            <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="{{ __('installations.search') }}">
        </div>
        <div class="col-md-3 col-lg-2">
            <select name="status" class="form-select">
                <option value="">{{ __('installations.all') }}</option>
                @foreach (\App\Modules\Installations\Models\Installation::STATUSES as $s)
                    <option value="{{ $s }}" @selected($statusFilter === $s)>{{ __('installations.'.$s) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3 col-lg-2">
            <select name="customer" class="form-select">
                <option value="">{{ __('installations.filter_customer') }}</option>
                @foreach ($customers as $c)
                    <option value="{{ $c->id }}" @selected(request()->query('customer') === $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3 col-lg-2">
            <select name="product" class="form-select">
                <option value="">{{ __('installations.filter_product') }}</option>
                @foreach ($products as $p)
                    <option value="{{ $p->id }}" @selected(request()->query('product') === $p->id)>{{ $p->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-secondary">بحث</button>
        </div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ __('installations.name') }}</th>
                        <th>{{ __('installations.uid') }}</th>
                        <th>{{ __('installations.customer') }}</th>
                        <th>{{ __('installations.product') }}</th>
                        <th>{{ __('installations.status') }}</th>
                        <th>{{ __('connector.connection_status') }}</th>
                        <th>{{ __('installations.db_strategy') }}</th>
                        <th>{{ __('installations.credentials_count') }}</th>
                        <th>{{ __('installations.deployments_count') }}</th>
                        <th>{{ __('installations.created_at') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($installations as $installation)
                        <tr>
                            <td><a href="{{ route('installations.show', $installation) }}" class="fw-semibold text-decoration-none">{{ $installation->name }}</a></td>
                            <td><code class="small-code">{{ $installation->uid }}</code></td>
                            <td>{{ $installation->customer?->name ?? '—' }}</td>
                            <td>{{ $installation->product?->name ?? '—' }}</td>
                            <td><span class="badge badge-status-{{ $installation->status }}">{{ __('installations.'.$installation->status) }}</span></td>
                            <td>
                                <span class="badge badge-connection-{{ $installation->connection_status }}">{{ __('connector.connection_'.$installation->connection_status) }}</span>
                                @can('monitoring.view')
                                    <a href="{{ route('monitoring.show', $installation) }}" class="ms-1 small text-decoration-none">{{ __('connector.heartbeats') }}</a>
                                @endcan
                            </td>
                            <td class="small">{{ __('installations.db_strategy_'.$installation->db_strategy) }}</td>
                            <td>{{ $installation->credentials_count }}</td>
                            <td>{{ $installation->deployments_count }}</td>
                            <td>{{ \App\Support\Display::datetime($installation->created_at) }}</td>
                            <td class="text-end">
                                @can('installations.update')
                                    <a href="{{ route('installations.edit', $installation) }}" class="btn btn-sm btn-outline-secondary">{{ __('installations.edit') }}</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="text-center text-muted py-4">{{ __('installations.empty_state') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white">{{ $installations->links() }}</div>
    </div>
@endsection
