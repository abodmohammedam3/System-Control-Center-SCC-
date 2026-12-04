@extends('layouts.admin')

@section('title', __('releases.create'))

@section('content')
    <h1 class="h4 mb-3">{{ __('releases.create') }}</h1>

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="POST" action="{{ route('releases.store') }}">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="product_id">{{ __('releases.fields.product') }} *</label>
                        <select name="product_id" id="product_id" class="form-select @error('product_id') is-invalid @enderror" required>
                            <option value="">—</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" @selected(old('product_id') === $product->id)>{{ $product->name }} ({{ $product->code }})</option>
                            @endforeach
                        </select>
                        @error('product_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="component_id">{{ __('releases.fields.component') }} *</label>
                        <select name="component_id" id="component_id" class="form-select @error('component_id') is-invalid @enderror" required>
                            <option value="">—</option>
                            @foreach ($products as $product)
                                <optgroup label="{{ $product->name }}">
                                    @foreach ($product->components as $component)
                                        <option value="{{ $component->id }}" @selected(old('component_id') === $component->id)>
                                            {{ $component->name }}{{ $component->current_version ? ' — '.$component->current_version : '' }}
                                        </option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <div class="form-text small text-muted">الاختيار النهائي للمكون يجب أن يطابق المنتج — التحقق خادمي.</div>
                        @error('component_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="version">{{ __('releases.fields.version') }} *</label>
                        <input type="text" name="version" id="version" value="{{ old('version') }}" class="form-control @error('version') is-invalid @enderror" placeholder="1.2.0" required>
                        @error('version')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="channel">{{ __('releases.fields.channel') }} *</label>
                        <select name="channel" id="channel" class="form-select @error('channel') is-invalid @enderror" required>
                            @foreach ($channels as $channel)
                                <option value="{{ $channel }}" @selected(old('channel', 'stable') === $channel)>{{ __('releases.channel_'.$channel) }}</option>
                            @endforeach
                        </select>
                        @error('channel')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4 d-flex align-items-end gap-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_mandatory" id="is_mandatory" value="1" @checked((bool) old('is_mandatory'))>
                            <label class="form-check-label" for="is_mandatory">{{ __('releases.fields.is_mandatory') }}</label>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label" for="notes">{{ __('releases.fields.notes') }}</label>
                        <textarea name="notes" id="notes" rows="4" class="form-control @error('notes') is-invalid @enderror">{{ old('notes') }}</textarea>
                        @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="mandatory_after">{{ __('releases.fields.mandatory_after') }}</label>
                        <input type="datetime-local" name="mandatory_after" id="mandatory_after" value="{{ old('mandatory_after') }}" class="form-control @error('mandatory_after') is-invalid @enderror">
                        @error('mandatory_after')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="download_url">{{ __('releases.fields.download_url') }}</label>
                        <input type="url" name="download_url" id="download_url" value="{{ old('download_url') }}" class="form-control @error('download_url') is-invalid @enderror" placeholder="https://...">
                        @error('download_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="checksum_sha256">{{ __('releases.fields.checksum_sha256') }}</label>
                        <input type="text" name="checksum_sha256" id="checksum_sha256" value="{{ old('checksum_sha256') }}" class="form-control font-monospace @error('checksum_sha256') is-invalid @enderror" placeholder="64 حرفاً سداسياً">
                        @error('checksum_sha256')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="d-flex gap-2 mt-4">
                    <button type="submit" class="btn btn-primary">{{ __('releases.save') }}</button>
                    <a href="{{ route('releases.index') }}" class="btn btn-outline-secondary">{{ __('releases.title') }}</a>
                </div>
            </form>
        </div>
    </div>
@endsection
