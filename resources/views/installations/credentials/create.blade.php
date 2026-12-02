@extends('layouts.admin')

@section('title', __('installations.add_credential').': '.$installation->name)

@section('content')
    <h1 class="h4 mb-1">{{ __('installations.add_credential') }}</h1>
    <p class="text-muted small">{{ $installation->name }} — <code class="small-code">{{ $installation->uid }}</code></p>
    <p class="text-muted small">{{ __('installations.secret_once_hint') }}</p>

    <div class="card shadow-sm" style="max-width: 640px;">
        <div class="card-body">
            <form method="POST" action="{{ route('installations.credentials.store', $installation) }}">
                @csrf
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="expires_at">{{ __('installations.expires_at') }}</label>
                        <input id="expires_at" type="datetime-local" name="expires_at" value="{{ old('expires_at') }}" class="form-control @error('expires_at') is-invalid @enderror">
                        @error('expires_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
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
