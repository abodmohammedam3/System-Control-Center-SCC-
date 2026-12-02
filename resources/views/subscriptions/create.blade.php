@extends('layouts.admin')

@section('title', __('licensing.new_subscription'))

@section('content')
    <h1 class="h4 mb-1">{{ __('licensing.new_subscription_for', ['name' => $installation->name]) }}</h1>
    <p class="text-muted small">
        {{ $installation->customer->name }} / {{ $installation->product->name }} —
        <code class="small-code">{{ __('installations.uid') }}: {{ $installation->uid }}</code>
    </p>

    <div class="card shadow-sm" style="max-width: 760px;">
        <div class="card-body">
            <form method="POST" action="{{ route('subscriptions.store', $installation) }}">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="period_start">{{ __('licensing.period_start') }} *</label>
                        <input id="period_start" type="datetime-local" name="period_start"
                               value="{{ old('period_start', now()->format('Y-m-d\TH:i')) }}"
                               class="form-control @error('period_start') is-invalid @enderror" required>
                        @error('period_start')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="period_end">{{ __('licensing.period_end') }} *</label>
                        <input id="period_end" type="datetime-local" name="period_end"
                               value="{{ old('period_end', now()->addYear()->format('Y-m-d\TH:i')) }}"
                               class="form-control @error('period_end') is-invalid @enderror" required>
                        @error('period_end')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="license_id">{{ __('licensing.linked_license') }}</label>
                        <select id="license_id" name="license_id" class="form-select @error('license_id') is-invalid @enderror">
                            <option value="">{{ __('licensing.link_license_hint') }}</option>
                            @foreach ($licenses as $l)
                                <option value="{{ $l->id }}" @selected(old('license_id') === $l->id)>{{ $l->id }} — {{ __('licensing.status_'.$l->status) }}</option>
                            @endforeach
                        </select>
                        @error('license_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="external_ref">{{ __('licensing.external_ref') }}</label>
                        <input id="external_ref" type="text" name="external_ref" value="{{ old('external_ref') }}" class="form-control @error('external_ref') is-invalid @enderror" maxlength="100">
                        @error('external_ref')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="notes">{{ __('licensing.notes') }}</label>
                        <textarea id="notes" name="notes" rows="2" class="form-control @error('notes') is-invalid @enderror">{{ old('notes') }}</textarea>
                        @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="mt-3">
                    <button type="submit" class="btn btn-primary">{{ __('licensing.new_subscription') }}</button>
                    <a href="{{ route('installations.show', $installation) }}" class="btn btn-outline-secondary">رجوع</a>
                </div>
            </form>
        </div>
    </div>
@endsection
