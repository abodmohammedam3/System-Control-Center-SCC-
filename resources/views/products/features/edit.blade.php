@extends('layouts.admin')

@section('title', __('products.feature_edit').': '.$feature->name)

@section('content')
    <h1 class="h4 mb-3">{{ __('products.feature_edit') }} — {{ $feature->name }}</h1>

    <div class="card shadow-sm" style="max-width: 640px;">
        <div class="card-body">
            <form method="POST" action="{{ route('products.features.update', [$product, $feature]) }}">
                @csrf
                @method('PUT')
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="key">{{ __('products.feature_key') }}</label>
                        <input id="key" type="text" value="{{ $feature->key }}" class="form-control" readonly>
                        <div class="form-text">{{ __('products.feature_key_immutable') }}</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="name">{{ __('products.feature_name') }} *</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $feature->name) }}" class="form-control @error('name') is-invalid @enderror" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="description">{{ __('products.description') }} ({{ __('products.optional') }})</label>
                        <textarea id="description" name="description" rows="2" class="form-control @error('description') is-invalid @enderror">{{ old('description', $feature->description) }}</textarea>
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input id="default_enabled" class="form-check-input" type="checkbox" name="default_enabled" value="1" @checked(old('default_enabled', $feature->default_enabled))>
                            <label class="form-check-label" for="default_enabled">{{ __('products.feature_default') }}</label>
                        </div>
                    </div>
                </div>
                <div class="d-flex gap-2 mt-4">
                    <button type="submit" class="btn btn-primary">{{ __('products.save') }}</button>
                    <a href="{{ route('products.show', $product) }}" class="btn btn-outline-secondary">{{ __('products.cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
@endsection
