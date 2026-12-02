@extends('layouts.admin')

@section('title', __('iam.two_factor.recovery_title'))

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card shadow-sm border-warning">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">{{ __('iam.two_factor.recovery_title') }}</h1>
                    <div class="alert alert-warning">{{ __('iam.two_factor.recovery_note') }}</div>

                    <ul class="list-group list-group-flush">
                        @foreach ($codes as $code)
                            <li class="list-group-item"><code class="fs-5">{{ $code }}</code></li>
                        @endforeach
                    </ul>

                    <a href="{{ route('dashboard') }}" class="btn btn-primary mt-3">{{ __('iam.nav.dashboard') }}</a>
                </div>
            </div>
        </div>
    </div>
@endsection
