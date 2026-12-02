@extends('layouts.admin')

@section('title', __('iam.two_factor.setup_title'))

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">{{ __('iam.two_factor.setup_title') }}</h1>
                    <p class="text-muted">{{ __('iam.two_factor.setup_intro') }}</p>

                    <dl class="row">
                        <dt class="col-sm-3">{{ __('iam.two_factor.secret') }}</dt>
                        <dd class="col-sm-9"><code class="small-code">{{ $secret }}</code></dd>

                        <dt class="col-sm-3">{{ __('iam.two_factor.otpauth_uri') }}</dt>
                        <dd class="col-sm-9"><code class="small-code">{{ $uri }}</code></dd>
                    </dl>

                    <form method="POST" action="{{ route('2fa.confirm') }}" class="row g-3 mt-2">
                        @csrf
                        <div class="col-sm-6">
                            <label for="code" class="form-label">{{ __('iam.two_factor.code') }}</label>
                            <input id="code" type="text" name="code" class="form-control @error('code') is-invalid @enderror" required autofocus autocomplete="one-time-code" inputmode="numeric">
                            @error('code')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-sm-6 align-self-end">
                            <button type="submit" class="btn btn-primary">{{ __('iam.two_factor.confirm') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
