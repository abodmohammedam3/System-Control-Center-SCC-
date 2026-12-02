@extends('layouts.admin')

@section('title', __('products.component_edit').': '.$component->name)

@section('content')
    <h1 class="h4 mb-3">{{ __('products.component_edit') }} — {{ $component->name }}</h1>

    <div class="card shadow-sm" style="max-width: 640px;">
        <div class="card-body">
            <form method="POST" action="{{ route('products.components.update', [$product, $component]) }}">
                @csrf
                @method('PUT')
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="name">{{ __('products.component_name') }} *</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $component->name) }}" class="form-control @error('name') is-invalid @enderror" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="type">{{ __('products.component_type') }} *</label>
                        <select id="type" name="type" class="form-select @error('type') is-invalid @enderror" required>
                            @foreach (\App\Modules\Products\Models\ProductComponent::TYPES as $type)
                                <option value="{{ $type }}" @selected(old('type', $component->type) === $type)>{{ __('products.type_'.$type) }}</option>
                            @endforeach
                        </select>
                        @error('type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="current_version">{{ __('products.component_version') }}</label>
                        <input id="current_version" type="text" name="current_version" value="{{ old('current_version', $component->current_version) }}" class="form-control @error('current_version') is-invalid @enderror">
                        @error('current_version')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="form-check form-switch">
                            <input id="is_required" class="form-check-input" type="checkbox" name="is_required" value="1" @checked(old('is_required', $component->is_required))>
                            <label class="form-check-label" for="is_required">{{ __('products.component_is_required') }}</label>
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
