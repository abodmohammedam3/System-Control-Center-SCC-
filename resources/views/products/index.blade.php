@extends('layouts.admin')

@section('title', __('products.title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h1 class="h4 mb-0">{{ __('products.title') }}</h1>
        @can('products.create')
            <a href="{{ route('products.create') }}" class="btn btn-primary">{{ __('products.add') }}</a>
        @endcan
    </div>

    <form method="GET" action="{{ route('products.index') }}" class="row g-2 mb-3">
        <div class="col-md-6 col-lg-4">
            <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="{{ __('products.search') }}">
        </div>
        <div class="col-md-3 col-lg-2">
            <select name="status" class="form-select">
                <option value="">{{ __('products.all') }}</option>
                @foreach (\App\Modules\Products\Models\Product::STATUSES as $s)
                    <option value="{{ $s }}" @selected($statusFilter === $s)>{{ __('products.'.$s) }}</option>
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
                        <th>{{ __('products.code') }}</th>
                        <th>{{ __('products.name') }}</th>
                        <th>{{ __('products.current_version') }}</th>
                        <th>{{ __('products.status') }}</th>
                        <th>{{ __('products.components_count') }}</th>
                        <th>{{ __('products.created_at') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($products as $product)
                        <tr>
                            <td><code class="small-code">{{ $product->code }}</code></td>
                            <td><a href="{{ route('products.show', $product) }}" class="fw-semibold text-decoration-none">{{ $product->name }}</a></td>
                            <td>{{ $product->current_version ?? '—' }}</td>
                            <td><span class="badge badge-status-{{ $product->status }}">{{ __('products.'.$product->status) }}</span></td>
                            <td>{{ $product->components_count }}</td>
                            <td>{{ \App\Support\Display::datetime($product->created_at) }}</td>
                            <td class="text-end">
                                @can('products.update')
                                    <a href="{{ route('products.edit', $product) }}" class="btn btn-sm btn-outline-secondary">{{ __('products.edit') }}</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">{{ __('products.no_records') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white">{{ $products->links() }}</div>
    </div>
@endsection
