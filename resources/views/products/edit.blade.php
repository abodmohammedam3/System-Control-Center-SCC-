@extends('layouts.admin')

@section('title', __('products.edit_title').': '.$product->name)

@section('content')
    <h1 class="h4 mb-3">{{ __('products.edit_title') }}: {{ $product->name }}</h1>

    <div class="card shadow-sm" style="max-width: 720px;">
        <div class="card-body">
            <form method="POST" action="{{ route('products.update', $product) }}">
                @csrf
                @method('PUT')
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="code">{{ __('products.code') }} @if ($product->status !== 'draft') * @endif</label>
                        <input id="code" type="text" name="code" value="{{ old('code', $product->code) }}" class="form-control @error('code') is-invalid @enderror" @if ($product->status !== 'draft') readonly @endif required>
                        @if ($product->status !== 'draft')
                            <div class="form-text">{{ __('products.code_immutable') }}</div>
                        @else
                            <div class="form-text">{{ __('products.code_hint') }}</div>
                        @endif
                        @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="name">{{ __('products.name') }} *</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $product->name) }}" class="form-control @error('name') is-invalid @enderror" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="current_version">{{ __('products.current_version') }}</label>
                        <input id="current_version" type="text" name="current_version" value="{{ old('current_version', $product->current_version) }}" class="form-control @error('current_version') is-invalid @enderror">
                        @error('current_version')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="description">{{ __('products.description') }} ({{ __('products.optional') }})</label>
                        <textarea id="description" name="description" rows="3" class="form-control @error('description') is-invalid @enderror">{{ old('description', $product->description) }}</textarea>
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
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
