@extends('layouts.admin')

@section('title', __('products.create_title'))

@section('content')
    <h1 class="h4 mb-3">{{ __('products.create_title') }}</h1>

    <div class="card shadow-sm" style="max-width: 720px;">
        <div class="card-body">
            <form method="POST" action="{{ route('products.store') }}">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="code">{{ __('products.code') }} *</label>
                        <input id="code" type="text" name="code" value="{{ old('code') }}" class="form-control @error('code') is-invalid @enderror" required>
                        <div class="form-text">{{ __('products.code_hint') }}</div>
                        @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="name">{{ __('products.name') }} *</label>
                        <input id="name" type="text" name="name" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="current_version">{{ __('products.current_version') }}</label>
                        <input id="current_version" type="text" name="current_version" value="{{ old('current_version') }}" class="form-control @error('current_version') is-invalid @enderror">
                        @error('current_version')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="description">{{ __('products.description') }} ({{ __('products.optional') }})</label>
                        <textarea id="description" name="description" rows="3" class="form-control @error('description') is-invalid @enderror">{{ old('description') }}</textarea>
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="d-flex gap-2 mt-4">
                    <button type="submit" class="btn btn-primary">{{ __('products.save') }}</button>
                    <a href="{{ route('products.index') }}" class="btn btn-outline-secondary">{{ __('products.cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
@endsection
