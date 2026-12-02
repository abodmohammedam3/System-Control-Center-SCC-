@extends('layouts.admin')

@section('title', __('installations.add'))

@section('content')
    <h1 class="h4 mb-1">{{ __('installations.add') }}</h1>
    <p class="text-muted small">{{ __('installations.wizard_note') }}</p>

    @if ($customers->isEmpty() || $products->isEmpty())
        <div class="alert alert-warning">{{ __('installations.no_customer_or_product') }}</div>
        <a href="{{ route('customers.index') }}" class="btn btn-outline-secondary">العملاء</a>
        <a href="{{ route('products.index') }}" class="btn btn-outline-secondary">المنتجات</a>
    @else
        <div class="card shadow-sm" style="max-width: 760px;">
            <div class="card-body">
                <form method="POST" action="{{ route('installations.store') }}">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="customer_id">{{ __('installations.customer') }} *</label>
                            <select id="customer_id" name="customer_id" class="form-select @error('customer_id') is-invalid @enderror" required>
                                <option value="">{{ __('installations.select_customer') }}</option>
                                @foreach ($customers as $c)
                                    <option value="{{ $c->id }}" @selected(old('customer_id') === $c->id)>{{ $c->name }}</option>
                                @endforeach
                            </select>
                            @error('customer_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="product_id">{{ __('installations.product') }} *</label>
                            <select id="product_id" name="product_id" class="form-select @error('product_id') is-invalid @enderror" required>
                                <option value="">{{ __('installations.select_product') }}</option>
                                @foreach ($products as $p)
                                    <option value="{{ $p->id }}" @selected(old('product_id') === $p->id)>{{ $p->name }} ({{ $p->code }})</option>
                                @endforeach
                            </select>
                            @error('product_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="name">{{ __('installations.name') }} *</label>
                            <input id="name" type="text" name="name" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" required>
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="db_strategy">{{ __('installations.db_strategy') }} *</label>
                            <select id="db_strategy" name="db_strategy" class="form-select @error('db_strategy') is-invalid @enderror" required>
                                @foreach (\App\Modules\Installations\Models\Installation::DB_STRATEGIES as $strategy)
                                    <option value="{{ $strategy }}" @selected(old('db_strategy', 'shared_database') === $strategy)>{{ __('installations.db_strategy_'.$strategy) }}</option>
                                @endforeach
                            </select>
                            @error('db_strategy')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="tenant_id">{{ __('installations.tenant_id') }}</label>
                            <input id="tenant_id" type="text" name="tenant_id" value="{{ old('tenant_id') }}" class="form-control @error('tenant_id') is-invalid @enderror">
                            @error('tenant_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="heartbeat_interval_sec">{{ __('installations.heartbeat_interval_sec') }} *</label>
                            <input id="heartbeat_interval_sec" type="number" name="heartbeat_interval_sec" value="{{ old('heartbeat_interval_sec', 300) }}" min="60" max="3600" class="form-control @error('heartbeat_interval_sec') is-invalid @enderror" required>
                            @error('heartbeat_interval_sec')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="offline_after_missed">{{ __('installations.offline_after_missed') }} *</label>
                            <input id="offline_after_missed" type="number" name="offline_after_missed" value="{{ old('offline_after_missed', 3) }}" min="1" max="60" class="form-control @error('offline_after_missed') is-invalid @enderror" required>
                            @error('offline_after_missed')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="notes">{{ __('installations.notes') }}</label>
                            <textarea id="notes" name="notes" rows="3" class="form-control @error('notes') is-invalid @enderror">{{ old('notes') }}</textarea>
                            @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary">{{ __('installations.save') }}</button>
                        <a href="{{ route('installations.index') }}" class="btn btn-outline-secondary">{{ __('installations.cancel') }}</a>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endsection
