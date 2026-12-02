@extends('layouts.admin')

@section('title', __('customers.edit_title').': '.$customer->name)

@section('content')
    <h1 class="h4 mb-3">{{ __('customers.edit_title') }}: {{ $customer->name }}</h1>

    <div class="card shadow-sm" style="max-width: 720px;">
        <div class="card-body">
            <form method="POST" action="{{ route('customers.update', $customer) }}">
                @csrf
                @method('PUT')
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="name">{{ __('customers.name') }} *</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $customer->name) }}" class="form-control @error('name') is-invalid @enderror" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="legal_name">{{ __('customers.legal_name') }}</label>
                        <input id="legal_name" type="text" name="legal_name" value="{{ old('legal_name', $customer->legal_name) }}" class="form-control @error('legal_name') is-invalid @enderror">
                        @error('legal_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="contact_name">{{ __('customers.contact_name') }}</label>
                        <input id="contact_name" type="text" name="contact_name" value="{{ old('contact_name', $customer->contact_name) }}" class="form-control @error('contact_name') is-invalid @enderror">
                        @error('contact_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="country">{{ __('customers.country') }}</label>
                        <input id="country" type="text" name="country" value="{{ old('country', $customer->country) }}" class="form-control @error('country') is-invalid @enderror">
                        @error('country')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="email">{{ __('customers.email') }}</label>
                        <input id="email" type="email" name="email" value="{{ old('email', $customer->email) }}" class="form-control @error('email') is-invalid @enderror">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="phone">{{ __('customers.phone') }}</label>
                        <input id="phone" type="text" name="phone" value="{{ old('phone', $customer->phone) }}" class="form-control @error('phone') is-invalid @enderror">
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="notes">{{ __('customers.notes') }} ({{ __('customers.optional') }})</label>
                        <textarea id="notes" name="notes" rows="3" class="form-control @error('notes') is-invalid @enderror">{{ old('notes', $customer->notes) }}</textarea>
                        @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="d-flex gap-2 mt-4">
                    <button type="submit" class="btn btn-primary">{{ __('customers.save') }}</button>
                    <a href="{{ route('customers.show', $customer) }}" class="btn btn-outline-secondary">{{ __('customers.cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
@endsection
