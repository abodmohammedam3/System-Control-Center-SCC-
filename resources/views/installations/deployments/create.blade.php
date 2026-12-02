@extends('layouts.admin')

@section('title', __('installations.add_deployment').': '.$installation->name)

@section('content')
    <h1 class="h4 mb-1">{{ __('installations.add_deployment') }}</h1>
    <p class="text-muted small">{{ $installation->name }} — {{ __('installations.product') }}: {{ $installation->product->name }}</p>

    <div class="card shadow-sm" style="max-width: 760px;">
        <div class="card-body">
            <form method="POST" action="{{ route('installations.deployments.store', $installation) }}">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="component_id">{{ __('installations.component') }} *</label>
                        <select id="component_id" name="component_id" class="form-select @error('component_id') is-invalid @enderror" required>
                            <option value="">{{ __('installations.select_component') }}</option>
                            @foreach ($components as $component)
                                <option value="{{ $component->id }}" @selected(old('component_id', $selectedComponentId) === $component->id)>{{ $component->name }} ({{ __('products.type_'.$component->type) }})</option>
                            @endforeach
                        </select>
                        @error('component_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="hosting_type">{{ __('installations.hosting_type') }} *</label>
                        <select id="hosting_type" name="hosting_type" class="form-select @error('hosting_type') is-invalid @enderror" required>
                            @foreach (\App\Modules\Installations\Models\Deployment::HOSTING_TYPES as $hostingType)
                                <option value="{{ $hostingType }}" @selected(old('hosting_type', 'customer_hosted') === $hostingType)>{{ __('installations.hosting_'.$hostingType) }}</option>
                            @endforeach
                        </select>
                        @error('hosting_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="isolation">{{ __('installations.isolation') }} *</label>
                        <select id="isolation" name="isolation" class="form-select @error('isolation') is-invalid @enderror" required>
                            @foreach (\App\Modules\Installations\Models\Deployment::ISOLATIONS as $isolation)
                                <option value="{{ $isolation }}" @selected(old('isolation', 'shared_environment') === $isolation)>{{ __('installations.isolation_'.$isolation) }}</option>
                            @endforeach
                        </select>
                        @error('isolation')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="version">{{ __('installations.version') }}</label>
                        <input id="version" type="text" name="version" value="{{ old('version') }}" class="form-control @error('version') is-invalid @enderror">
                        @error('version')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="base_url">{{ __('installations.base_url') }}</label>
                        <input id="base_url" type="url" name="base_url" value="{{ old('base_url') }}" placeholder="https://" class="form-control @error('base_url') is-invalid @enderror">
                        @error('base_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="notes">{{ __('installations.notes') }}</label>
                        <textarea id="notes" name="notes" rows="2" class="form-control @error('notes') is-invalid @enderror">{{ old('notes') }}</textarea>
                        @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="d-flex gap-2 mt-4">
                    <button type="submit" class="btn btn-primary">{{ __('installations.save') }}</button>
                    <a href="{{ route('installations.show', $installation) }}" class="btn btn-outline-secondary">{{ __('installations.cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
@endsection
