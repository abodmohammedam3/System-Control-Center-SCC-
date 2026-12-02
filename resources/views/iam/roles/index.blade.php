@extends('layouts.admin')

@section('title', __('iam.roles.title'))

@section('content')
    <h1 class="h4 mb-2">{{ __('iam.roles.title') }}</h1>
    <p class="text-muted">{{ __('iam.roles.matrix_note') }}</p>

    @foreach ($roles as $role)
        <div class="card shadow-sm mb-3">
            <div class="card-header d-flex justify-content-between">
                <strong>{{ $role->title }}</strong>
                <span class="text-muted small">{{ $role->users->count() }} {{ __('iam.roles.users_count') }}</span>
            </div>
            <div class="card-body">
                @if ($role->description)
                    <p class="text-muted mb-2">{{ $role->description }}</p>
                @endif
                <div class="d-flex flex-wrap gap-1">
                    @forelse ($role->permissions as $permission)
                        <span class="badge text-bg-light border"><code>{{ $permission->name }}</code> — {{ $permission->title }}</span>
                    @empty
                        <span class="text-muted">{{ $role->name === 'platform_admin' ? 'كل الصلاحيات (تجاوز فحوص Gate::before)' : 'لا صلاحيات' }}</span>
                    @endforelse
                </div>
            </div>
        </div>
    @endforeach
@endsection
