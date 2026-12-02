@extends('layouts.admin')

@section('title', __('installations.edit').': '.$installation->name)

@section('content')
    <h1 class="h4 mb-3">{{ __('installations.edit') }} — {{ $installation->name }}</h1>

    <div class="card shadow-sm" style="max-width: 760px;">
        <div class="card-body">
            <form method="POST" action="{{ route('installations.update', $installation) }}">
                @csrf
                @method('PUT')
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="name">{{ __('installations.name') }} *</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $installation->name) }}" class="form-control @error('name') is-invalid @enderror" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="db_strategy">{{ __('installations.db_strategy') }} *</label>
                        <select id="db_strategy" name="db_strategy" class="form-select @error('db_strategy') is-invalid @enderror" required>
                            @foreach (\App\Modules\Installations\Models\Installation::DB_STRATEGIES as $strategy)
                                <option value="{{ $strategy }}" @selected(old('db_strategy', $installation->db_strategy) === $strategy)>{{ __('installations.db_strategy_'.$strategy) }}</option>
                            @endforeach
                        </select>
                        @error('db_strategy')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="tenant_id">{{ __('installations.tenant_id') }}</label>
                        <input id="tenant_id" type="text" name="tenant_id" value="{{ old('tenant_id', $installation->tenant_id) }}" class="form-control @error('tenant_id') is-invalid @enderror">
                        @error('tenant_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="heartbeat_interval_sec">{{ __('installations.heartbeat_interval_sec') }} *</label>
                        <input id="heartbeat_interval_sec" type="number" name="heartbeat_interval_sec" value="{{ old('heartbeat_interval_sec', $installation->heartbeat_interval_sec) }}" min="60" max="3600" class="form-control @error('heartbeat_interval_sec') is-invalid @enderror" required>
                        @error('heartbeat_interval_sec')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="offline_after_missed">{{ __('installations.offline_after_missed') }} *</label>
                        <input id="offline_after_missed" type="number" name="offline_after_missed" value="{{ old('offline_after_missed', $installation->offline_after_missed) }}" min="1" max="60" class="form-control @error('offline_after_missed') is-invalid @enderror" required>
                        @error('offline_after_missed')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="notes">{{ __('installations.notes') }}</label>
                        <textarea id="notes" name="notes" rows="3" class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $installation->notes) }}</textarea>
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
