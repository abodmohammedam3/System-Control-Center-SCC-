@extends('layouts.admin')

@section('title', __('settings.title'))

@section('content')
    <h1 class="h4 mb-2">{{ __('settings.title') }}</h1>
    <p class="text-muted">{{ __('settings.note') }}</p>

    <div class="card shadow-sm">
        <div class="card-body p-4">
            <form method="POST" action="{{ route('settings.update') }}">
                @csrf
                @method('PUT')

                <div class="row g-3">
                    @can('settings.manage')
                        @foreach ($definitions as $key => $definition)
                            <div class="col-md-6">
                                <label class="form-label">{{ __('settings.keys.'.$key) }} <code class="small">{{ $key }}</code></label>
                                @if (($definition['type'] ?? 'integer') === 'array')
                                    <input type="text" name="settings[{{ $key }}]" value="{{ old('settings.'.$key, implode(',', (array) ($values[$key] ?? []))) }}" class="form-control @error('settings.'.$key) is-invalid @enderror">
                                    <div class="form-text">قيم مفصولة بفواصل، مثل: 30,14,7,1</div>
                                @elseif (($definition['type'] ?? 'integer') === 'boolean')
                                    {{-- M8: مفاتيح التفعيل/التعطيل — قيمة 1/0 من checkboxes --}}
                                    <input type="hidden" name="settings[{{ $key }}]" value="0">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" value="1" name="settings[{{ $key }}]"
                                            @checked((bool) old('settings.'.$key, (bool) ($values[$key] ?? false)))
                                            id="setting_{{ $key }}">
                                        <label class="form-check-label small" for="setting_{{ $key }}">{{ ($values[$key] ?? false) ? __('common.enabled') : __('common.disabled_label') }}</label>
                                    </div>
                                    <div class="form-text">تفعيل/تعطيل بقرار صريح — يفرض خادمياً في الـ Actions.</div>
                                @elseif (($definition['type'] ?? 'integer') === 'string')
                                    <input type="text" name="settings[{{ $key }}]" value="{{ old('settings.'.$key, $values[$key] ?? '') }}" maxlength="{{ $definition['max'] ?? null }}" class="form-control @error('settings.'.$key) is-invalid @enderror">
                                    <div class="form-text">نص حر @if (isset($definition['max']))— الحد الأقصى {{ $definition['max'] }} حرفاً@endif</div>
                                @else
                                    <input type="number" name="settings[{{ $key }}]" value="{{ old('settings.'.$key, $values[$key]) }}" min="{{ $definition['min'] }}" max="{{ $definition['max'] }}" class="form-control @error('settings.'.$key) is-invalid @enderror">
                                    <div class="form-text">النطاق: {{ $definition['min'] }} – {{ $definition['max'] }}</div>
                                @endif
                                @error('settings.'.$key)<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        @endforeach
                    @else
                        @foreach ($definitions as $key => $definition)
                            <div class="col-md-6">
                                <label class="form-label">{{ __('settings.keys.'.$key) }}</label>
                                <input type="text" value="@if (is_array($values[$key] ?? null)){{ implode(',', $values[$key]) }}@else{{ $values[$key] ?? '' }}@endif" class="form-control" readonly>
                            </div>
                        @endforeach
                        <div class="col-12"><div class="alert alert-info mb-0">عرض فقط — تعديل الإعدادات يتطلب صلاحية settings.manage.</div></div>
                    @endcan
                </div>

                @can('settings.manage')
                    <button type="submit" class="btn btn-primary mt-4">{{ __('settings.save') }}</button>
                @endcan
            </form>
        </div>
    </div>
@endsection
