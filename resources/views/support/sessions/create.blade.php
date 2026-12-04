@extends('layouts.admin')

@section('title', __('support.new_session'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-0">{{ __('support.new_session') }}</h1>
            <p class="text-muted small mb-0">{{ __('support.new_session_hint') }}</p>
        </div>
        <a href="{{ route('support.sessions.index') }}" class="btn btn-outline-secondary">{{ __('support.sessions') }}</a>
    </div>

    @if ($installations->isEmpty())
        <div class="alert alert-warning">{{ __('support.no_supportable_installations') }}</div>
    @endif

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="POST" action="{{ route('support.sessions.store') }}">
                @csrf

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="installation_id" class="form-label">{{ __('support.field_installation') }} <span class="text-danger">*</span></label>
                        <select name="installation_id" id="installation_id" class="form-select @error('installation_id') is-invalid @enderror" required>
                            <option value="">—</option>
                            @foreach ($installations as $installation)
                                <option value="{{ $installation->id }}" @selected(old('installation_id') === $installation->id)
                                    data-authorizations="{{ json_encode($authorizations->where('installation_id', $installation->id)->map(fn ($a) => ['id' => $a->id, 'label' => __('support.authorizations_title').': '.implode(', ', $a->scopes).' — '.$a->valid_until->format('Y-m-d H:i')]->values())->values()) }}">
                                    {{ $installation->name }} — {{ $installation->customer?->name }} / {{ $installation->product?->name }} ({{ $installation->uid }})
                                </option>
                            @endforeach
                        </select>
                        @error('installation_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-md-6">
                        <label for="agent_id" class="form-label">{{ __('support.field_agent') }} <span class="text-danger">*</span></label>
                        <select name="agent_id" id="agent_id" class="form-select @error('agent_id') is-invalid @enderror" required>
                            <option value="">—</option>
                            @foreach ($agents as $agent)
                                <option value="{{ $agent->id }}" @selected((string) old('agent_id') === (string) $agent->id)>{{ $agent->name }}</option>
                            @endforeach
                        </select>
                        @error('agent_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-md-6">
                        <label for="duration" class="form-label">{{ __('support.field_duration') }} <span class="text-danger">*</span></label>
                        <input type="number" name="duration" id="duration" min="15" max="{{ $maxDuration }}"
                            value="{{ old('duration', $defaultDuration) }}"
                            class="form-control @error('duration') is-invalid @enderror" required>
                        <div class="form-text">{{ __('support.duration_out_of_range', ['max' => $maxDuration]) }}</div>
                        @error('duration')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    @if ($preauthEnabled)
                        <div class="col-md-6">
                            <label for="authorization_id" class="form-label">{{ __('support.field_authorization') }}</label>
                            <select name="authorization_id" id="authorization_id" class="form-select @error('authorization') is-invalid @enderror">
                                <option value="">{{ __('support.authorization_none') }}</option>
                            </select>
                            <div class="form-text">{{ __('support.authorization_used') }}</div>
                        </div>
                    @endif

                    <div class="col-12">
                        <label class="form-label">{{ __('support.field_scopes') }} <span class="text-danger">*</span></label>
                        <div class="row g-2 @error('scopes') is-invalid @enderror">
                            @foreach ($scopes as $scope)
                                <div class="col-md-6">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="scopes[]" value="{{ $scope }}" id="scope_{{ $scope }}"
                                            @checked(in_array($scope, old('scopes', []), true))>
                                        <label class="form-check-label" for="scope_{{ $scope }}">
                                            <code>{{ $scope }}</code> — {{ __('support.scope_'.$scope) }}
                                        </label>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        @error('scopes')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-12">
                        <label for="reason" class="form-label">{{ __('support.field_reason') }} <span class="text-danger">*</span></label>
                        <textarea name="reason" id="reason" rows="3" required
                            class="form-control @error('reason') is-invalid @enderror"
                            placeholder="{{ __('support.field_reason') }}">{{ old('reason') }}</textarea>
                        @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-12">
                        <button type="submit" class="btn btn-primary">{{ __('support.create') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    @if ($preauthEnabled)
        <script>
            // تعبئة قائمة التفويضات المتاحة حسب التثبيت المختار — عرض فقط، والفحص النهائي خادمي
            document.getElementById('installation_id').addEventListener('change', function () {
                const select = document.getElementById('authorization_id');
                const option = this.options[this.selectedIndex];
                select.innerHTML = '<option value="">{{ __('support.authorization_none') }}</option>';
                if (! option || ! option.dataset.authorizations) { return; }
                JSON.parse(option.dataset.authorizations).forEach(function (auth) {
                    const el = document.createElement('option');
                    el.value = auth.id;
                    el.textContent = auth.label;
                    select.appendChild(el);
                });
            });
        </script>
    @endif
@endsection
