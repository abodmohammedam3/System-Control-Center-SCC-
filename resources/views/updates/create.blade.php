@extends('layouts.admin')

@section('title', __('updates.request_approval'))

@section('content')
    <h1 class="h4 mb-1">{{ __('updates.request_approval') }}</h1>
    <p class="text-muted small">{{ __('updates.silent_install_notice') }}</p>

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="POST" action="{{ route('updates.approvals.store') }}">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="installation_id">{{ __('updates.select_installation') }} *</label>
                        <select name="installation_id" id="installation_id" class="form-select @error('installation_id') is-invalid @enderror" required>
                            <option value="">—</option>
                            @foreach ($installations as $installation)
                                <option value="{{ $installation->id }}" @selected(old('installation_id') === $installation->id)>
                                    {{ $installation->name }} ({{ $installation->uid }}) — {{ $installation->customer?->name }} / {{ $installation->product?->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('installation_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="release_id">{{ __('updates.select_release') }} *</label>
                        <select name="release_id" id="release_id" class="form-select @error('release_id') is-invalid @enderror" required>
                            <option value="">—</option>
                            @foreach ($releases as $release)
                                <option value="{{ $release->id }}" @selected(old('release_id') === $release->id)>
                                    {{ $release->version }} — {{ $release->product?->name }} / {{ $release->component?->name }}
                                    ({{ __('releases.channel_'.$release->channel) }}){{ $release->is_mandatory ? ' — '. __('updates.is_mandatory') : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('release_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text small text-muted">{{ __('updates.no_updates_available') }}</div>
                    </div>
                </div>
                <div class="d-flex gap-2 mt-4">
                    <button type="submit" class="btn btn-primary">{{ __('updates.request') }}</button>
                    <a href="{{ route('updates.index') }}" class="btn btn-outline-secondary">{{ __('updates.back_to_updates') }}</a>
                </div>
            </form>
        </div>
    </div>
@endsection
