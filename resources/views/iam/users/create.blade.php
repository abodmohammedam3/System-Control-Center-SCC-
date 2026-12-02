@extends('layouts.admin')

@section('title', __('iam.users.add'))

@section('content')
    <h1 class="h4 mb-3">{{ __('iam.users.add') }}</h1>

    <div class="card shadow-sm">
        <div class="card-body p-4">
            <form method="POST" action="{{ route('users.store') }}">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">{{ __('iam.users.name') }}</label>
                        <input type="text" name="name" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">{{ __('iam.users.email') }}</label>
                        <input type="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" required>
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">{{ __('iam.users.password') }}</label>
                        <input type="password" name="password" class="form-control @error('password') is-invalid @enderror" required autocomplete="new-password">
                        <div class="form-text">{{ __('iam.users.password_hint') }}</div>
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">{{ __('iam.users.timezone') }}</label>
                        <input type="text" name="timezone" value="{{ old('timezone', 'Asia/Riyadh') }}" class="form-control @error('timezone') is-invalid @enderror">
                        @error('timezone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">{{ __('iam.users.roles') }}</label>
                        @foreach ($roles as $role)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="roles[]" value="{{ $role->name }}" id="role-{{ $role->name }}" @checked(in_array($role->name, (array) old('roles', [])))>
                                <label class="form-check-label" for="role-{{ $role->name }}">{{ $role->title }}</label>
                            </div>
                        @endforeach
                        @error('roles')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">{{ __('iam.users.permissions') }}</label>
                        @foreach ($permissions as $permission)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission->name }}" id="perm-{{ $permission->name }}" @checked(in_array($permission->name, (array) old('permissions', [])))>
                                <label class="form-check-label" for="perm-{{ $permission->name }}"><code>{{ $permission->name }}</code> — {{ $permission->title }}</label>
                            </div>
                        @endforeach
                        @error('permissions')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                </div>

                <button type="submit" class="btn btn-primary mt-4">{{ __('iam.users.save') }}</button>
                <a href="{{ route('users.index') }}" class="btn btn-link mt-4">إلغاء</a>
            </form>
        </div>
    </div>
@endsection
