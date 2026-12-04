@extends('layouts.admin')

@section('title', __('releases.edit').' — '.$release->version)

@section('content')
    <h1 class="h4 mb-1">{{ __('releases.edit') }} — {{ $release->version }}</h1>
    <p class="text-muted small">{{ $release->product?->name }} / {{ $release->component?->name }}
        <span class="badge ms-1 @if($release->status === 'released') bg-success @elseif($release->status === 'withdrawn') bg-danger @else bg-secondary @endif">{{ __('releases.status_'.$release->status) }}</span>
    </p>

    <div class="card shadow-sm">
        <div class="card-body">
            @if ($release->status === 'withdrawn')
                <div class="alert alert-secondary">{{ __('releases.withdrawn_immutable') }}</div>
            @else
                <form method="POST" action="{{ route('releases.update', $release) }}">
                    @csrf
                    @method('PUT')
                    <div class="row g-3">
                        @if ($release->status === 'draft')
                            <div class="col-md-4">
                                <label class="form-label" for="version">{{ __('releases.fields.version') }} *</label>
                                <input type="text" name="version" id="version" value="{{ old('version', $release->version) }}" class="form-control @error('version') is-invalid @enderror" required>
                                @error('version')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="channel">{{ __('releases.fields.channel') }} *</label>
                                <select name="channel" id="channel" class="form-select @error('channel') is-invalid @enderror" required>
                                    @foreach ($channels as $channel)
                                        <option value="{{ $channel }}" @selected(old('channel', $release->channel) === $channel)>{{ __('releases.channel_'.$channel) }}</option>
                                    @endforeach
                                </select>
                                @error('channel')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-8">
                                <label class="form-label" for="download_url">{{ __('releases.fields.download_url') }}</label>
                                <input type="url" name="download_url" id="download_url" value="{{ old('download_url', $release->download_url) }}" class="form-control @error('download_url') is-invalid @enderror">
                                @error('download_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-8">
                                <label class="form-label" for="checksum_sha256">{{ __('releases.fields.checksum_sha256') }}</label>
                                <input type="text" name="checksum_sha256" id="checksum_sha256" value="{{ old('checksum_sha256', $release->checksum_sha256) }}" class="form-control font-monospace @error('checksum_sha256') is-invalid @enderror">
                                @error('checksum_sha256')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        @else
                            <div class="col-md-12">
                                <div class="alert alert-info small mb-0">
                                    الإصدار المنشور ثابت هويته (الإصدار والقناة ومصدر الحزمة) — التعديل المتاح للإلزامية والملاحظات فقط.
                                </div>
                            </div>
                        @endif
                        <div class="col-md-4 d-flex align-items-end gap-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_mandatory" id="is_mandatory" value="1" @checked(old('is_mandatory', $release->is_mandatory))>
                                <label class="form-check-label" for="is_mandatory">{{ __('releases.fields.is_mandatory') }}</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="mandatory_after">{{ __('releases.fields.mandatory_after') }}</label>
                            <input type="datetime-local" name="mandatory_after" id="mandatory_after" value="{{ old('mandatory_after', $release->mandatory_after?->format('Y-m-d\TH:i')) }}" class="form-control @error('mandatory_after') is-invalid @enderror">
                            @error('mandatory_after')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-12">
                            <label class="form-label" for="notes">{{ __('releases.fields.notes') }}</label>
                            <textarea name="notes" id="notes" rows="4" class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $release->notes) }}</textarea>
                            @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary">{{ __('releases.save') }}</button>
                        <a href="{{ route('releases.show', $release) }}" class="btn btn-outline-secondary">{{ __('releases.title') }}</a>
                    </div>
                </form>
            @endif
        </div>
    </div>
@endsection
