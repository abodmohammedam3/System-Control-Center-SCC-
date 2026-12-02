@extends('layouts.admin')

@section('title', __('iam.users.title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h1 class="h4 mb-0">{{ __('iam.users.title') }}</h1>
        @can('users.create')
            <a href="{{ route('users.create') }}" class="btn btn-primary">{{ __('iam.users.add') }}</a>
        @endcan
    </div>

    <form method="GET" action="{{ route('users.index') }}" class="row g-2 mb-3">
        <div class="col-md-6 col-lg-4">
            <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="{{ __('iam.users.search') }}">
        </div>
        <div class="col-md-3 col-lg-2">
            <select name="status" class="form-select">
                <option value="">{{ __('iam.users.all') }}</option>
                <option value="active" @selected($statusFilter === 'active')>{{ __('iam.users.active') }}</option>
                <option value="disabled" @selected($statusFilter === 'disabled')>{{ __('iam.users.disabled') }}</option>
            </select>
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-secondary">بحث</button>
        </div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ __('iam.users.name') }}</th>
                        <th>{{ __('iam.users.email') }}</th>
                        <th>{{ __('iam.users.status') }}</th>
                        <th>{{ __('iam.users.roles') }}</th>
                        <th>{{ __('iam.users.two_factor') }}</th>
                        <th>{{ __('iam.users.last_login') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <td>{{ $user->name }}</td>
                            <td>{{ $user->email }}</td>
                            <td><span class="badge badge-status-{{ $user->status }}">{{ __('iam.users.'.$user->status) }}</span></td>
                            <td>{{ $user->roles->pluck('title')->implode('، ') ?: '—' }}</td>
                            <td>{{ $user->two_factor_enabled_at ? __('common.yes') : __('common.no') }}</td>
                            <td>{{ \App\Support\Display::datetime($user->last_login_at) ?? __('iam.users.never') }}</td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    @can('users.update')
                                        <a href="{{ route('users.edit', $user) }}" class="btn btn-sm btn-outline-secondary">{{ __('iam.users.edit') }}</a>
                                    @endcan
                                    @can('users.disable')
                                        @if ($user->id !== auth()->id())
                                            <button type="button" class="btn btn-sm btn-outline-{{ $user->status === 'active' ? 'danger' : 'success' }}" data-bs-toggle="modal" data-bs-target="#status-modal-{{ $user->id }}">
                                                {{ $user->status === 'active' ? __('iam.users.disable') : __('iam.users.enable') }}
                                            </button>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>

                        @can('users.disable')
                        <div class="modal fade" id="status-modal-{{ $user->id }}" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog">
                                <form class="modal-content" method="POST" action="{{ route('users.status', $user) }}">
                                    @csrf
                                    @method('PATCH')
                                    <div class="modal-header">
                                        <h5 class="modal-title">{{ __('iam.users.status_action') }}: {{ $user->name }}</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                                    </div>
                                    <div class="modal-body">
                                        <input type="hidden" name="status" value="{{ $user->status === 'active' ? 'disabled' : 'active' }}">
                                        <label class="form-label">{{ __('iam.users.reason') }}</label>
                                        <textarea name="reason" class="form-control" rows="2" required></textarea>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                                        <button type="submit" class="btn btn-{{ $user->status === 'active' ? 'danger' : 'success' }}">{{ __('iam.users.save') }}</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        @endcan
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">{{ __('iam.users.no_records') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white">{{ $users->links() }}</div>
    </div>
@endsection
