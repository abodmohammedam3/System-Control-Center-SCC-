@extends('layouts.admin')

@section('title', __('licensing.create'))

@section('content')
    <h1 class="h4 mb-1">{{ __('licensing.create_for', ['name' => $installation->name]) }}</h1>
    <p class="text-muted small">
        {{ $installation->customer->name }} / {{ $installation->product->name }} —
        <code class="small-code">{{ __('installations.uid') }}: {{ $installation->uid }}</code>
    </p>

    <div class="card shadow-sm" style="max-width: 760px;">
        <div class="card-body">
            <form method="POST" action="{{ route('licenses.store', $installation) }}">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="starts_at">{{ __('licensing.starts_at') }} *</label>
                        <input id="starts_at" type="datetime-local" name="starts_at"
                               value="{{ old('starts_at', now()->format('Y-m-d\TH:i')) }}"
                               class="form-control @error('starts_at') is-invalid @enderror" required>
                        @error('starts_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="ends_at">{{ __('licensing.ends_at') }} *</label>
                        <input id="ends_at" type="datetime-local" name="ends_at"
                               value="{{ old('ends_at', now()->addYear()->format('Y-m-d\TH:i')) }}"
                               class="form-control @error('ends_at') is-invalid @enderror" required>
                        @error('ends_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="grace_period_days">{{ __('licensing.grace_period_days') }} *</label>
                        <input id="grace_period_days" type="number" name="grace_period_days" min="0" max="30"
                               value="{{ old('grace_period_days', 7) }}"
                               class="form-control @error('grace_period_days') is-invalid @enderror" required>
                        <div class="form-text">{{ __('licensing.grace_period_days') }} — 7 أيام افتراضيًا (خطة التنفيذ §4.5)</div>
                        @error('grace_period_days')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="max_devices">{{ __('licensing.max_devices') }}</label>
                        <input id="max_devices" type="number" name="max_devices" min="1"
                               value="{{ old('max_devices') }}" class="form-control @error('max_devices') is-invalid @enderror">
                        @error('max_devices')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="max_users">{{ __('licensing.max_users') }}</label>
                        <input id="max_users" type="number" name="max_users" min="1"
                               value="{{ old('max_users') }}" class="form-control @error('max_users') is-invalid @enderror">
                        @error('max_users')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="notes">{{ __('licensing.notes') }}</label>
                        <textarea id="notes" name="notes" rows="2" class="form-control @error('notes') is-invalid @enderror">{{ old('notes') }}</textarea>
                        @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="mt-3">
                    <button type="submit" class="btn btn-primary">{{ __('licensing.create') }}</button>
                    <a href="{{ route('installations.show', $installation) }}" class="btn btn-outline-secondary">رجوع</a>
                </div>
            </form>
        </div>
    </div>

    <div class="alert alert-info mt-3 small" style="max-width: 760px;">
        قواعد الإصدار: ترخيص غير نهائي واحد لكل تثبيت (منع المزدوج) — السماح بين 0 و30 يومًا — التفعيل يوقّع الرمز ويصدره للتحقق المحلي.
    </div>
@endsection
