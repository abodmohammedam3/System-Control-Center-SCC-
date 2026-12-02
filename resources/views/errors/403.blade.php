@extends('layouts.auth')

@section('title', __('common.forbidden_title'))

@section('content')
    <div class="card shadow-sm border-danger">
        <div class="card-body p-4 text-center">
            <h1 class="h4 text-danger">{{ __('common.forbidden_title') }}</h1>
            <p class="text-muted">{{ __('common.forbidden_body') }}</p>
            <a href="{{ route('dashboard') }}" class="btn btn-outline-primary">{{ __('common.back_dashboard') }}</a>
        </div>
    </div>
@endsection
