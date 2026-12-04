@extends('layouts.admin')

@section('title', __('support.authorizations_title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-0">{{ __('support.authorizations_title') }}</h1>
            <p class="text-muted small mb-0">{{ __('support.authorizations_subtitle') }}</p>
        </div>
    </div>

    @if (! $preauthEnabled)
        <div class="alert alert-warning">{{ __('support.preauth_disabled') }}</div>
    @endif

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card shadow-sm mb-3">
                <div class="card-header fw-semibold">{{ __('support.new_authorization') }}</div>
                <div class="card-body">
                    @if ($preauthEnabled && $installations->isNotEmpty())
                        <form method="POST" action="{{ route('support.authorizations.store') }}">
                            @csrf

                            <div class="mb-2">
                                <label for="installation_id" class="form-label">{{ __('support.field_installation') }} <span class="text-danger">*</span></label>
                                <select name="installation_id" id="installation_id" class="form-select @error('installation_id') is-invalid @enderror" required>
                                    <option value="">—</option>
                                    @foreach ($installations as $installation)
                                        <option value="{{ $installation->id }}" @selected(old('installation_id') === $installation->id)>
                                            {{ $installation->name }} — {{ $installation->customer?->name }} ({{ $installation->uid }})
                                        </option>
                                    @endforeach
                                </select>
                                @error('installation_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>

                            <div class="mb-2">
                                <label class="form-label">{{ __('support.field_scopes') }} <span class="text-danger">*</span></label>
                                @foreach ($scopes as $scope)
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="scopes[]" value="{{ $scope }}" id="auth_scope_{{ $scope }}"
                                            @checked(in_array($scope, old('scopes', []), true))>
                                        <label class="form-check-label small" for="auth_scope_{{ $scope }}">
                                            <code>{{ $scope }}</code> — {{ __('support.scope_'.$scope) }}
                                        </label>
                                    </div>
                                @endforeach
                                @error('scopes')<div class="text-danger small">{{ $message }}</div>@enderror
                            </div>

                            <div class="mb-2">
                                <label for="valid_until" class="form-label">{{ __('support.field_valid_until') }} <span class="text-danger">*</span></label>
                                <input type="datetime-local" name="valid_until" id="valid_until"
                                    value="{{ old('valid_until') }}"
                                    class="form-control @error('valid_until') is-invalid @enderror" required>
                                @error('valid_until')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>

                            <div class="mb-2">
                                <label for="customer_ref" class="form-label">{{ __('support.field_customer_ref') }} <span class="text-danger">*</span></label>
                                <input type="text" name="customer_ref" id="customer_ref" value="{{ old('customer_ref') }}"
                                    class="form-control @error('created_by_customer_ref') is-invalid @enderror" required>
                                @error('created_by_customer_ref')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>

                            <div class="mb-3">
                                <label for="notes" class="form-label">{{ __('support.field_notes') }}</label>
                                <textarea name="notes" id="notes" rows="2" class="form-control">{{ old('notes') }}</textarea>
                            </div>

                            <button type="submit" class="btn btn-primary">{{ __('common.save') }}</button>
                        </form>
                    @else
                        <span class="text-muted small">—</span>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>{{ __('support.installation') }}</th>
                                <th>{{ __('support.scopes') }}</th>
                                <th>{{ __('support.valid_until') }}</th>
                                <th>{{ __('support.customer_ref') }}</th>
                                <th>{{ __('support.status') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($authorizations as $authorization)
                                <tr>
                                    <td>
                                        {{ $authorization->installation?->name }}
                                        <div class="small text-muted">{{ $authorization->installation?->uid }}</div>
                                    </td>
                                    <td>
                                        @foreach ($authorization->scopes ?? [] as $scope)
                                            <span class="badge bg-info-subtle text-info border">{{ $scope }}</span>
                                        @endforeach
                                    </td>
                                    <td class="small">{{ \App\Support\Display::datetime($authorization->valid_until) }}</td>
                                    <td class="small">{{ $authorization->created_by_customer_ref }}</td>
                                    <td>
                                        @if ($authorization->revoked_at)
                                            <span class="badge bg-danger">{{ __('support.authorization_state_revoked') }}</span>
                                        @elseif ($authorization->valid_until->isPast())
                                            <span class="badge bg-secondary">{{ __('support.authorization_state_expired') }}</span>
                                        @else
                                            <span class="badge bg-success">{{ __('support.authorization_state_valid') }}</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @if (! $authorization->revoked_at && $authorization->valid_until->isFuture())
                                            <form method="POST" action="{{ route('support.authorizations.revoke', $authorization) }}" class="d-flex gap-1 justify-content-end">
                                                @csrf
                                                <input type="hidden" name="reason" value="{{ __('support.revoke') }} — {{ $authorization->installation?->uid }}">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('support.revoke') }}</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">—</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="mt-3">{{ $authorizations->links() }}</div>
        </div>
    </div>
@endsection
