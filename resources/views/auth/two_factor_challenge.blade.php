@extends('layouts.auth')

@section('title', __('iam.two_factor.challenge_title'))

@section('content')
    <div class="card shadow-sm">
        <div class="card-body p-4">
            <h1 class="h4 mb-2 text-center">{{ __('iam.two_factor.challenge_title') }}</h1>
            <p class="text-muted text-center">{{ __('iam.two_factor.challenge_hint') }}</p>

            <form method="POST" action="{{ route('2fa.verify') }}">
                @csrf
                <div class="mb-3">
                    <label for="code" class="form-label">{{ __('iam.two_factor.code') }}</label>
                    <input id="code" type="text" name="code" class="form-control text-center @error('code') is-invalid @enderror" required autofocus autocomplete="one-time-code" inputmode="numeric">
                    @error('code')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <button type="submit" class="btn btn-primary w-100">{{ __('iam.two_factor.verify') }}</button>
            </form>

            <form method="POST" action="{{ route('logout') }}" class="mt-3">
                @csrf
                <button type="submit" class="btn btn-link w-100 text-muted">{{ __('iam.nav.logout') }}</button>
            </form>
        </div>
    </div>
@endsection
