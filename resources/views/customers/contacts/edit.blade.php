@extends('layouts.admin')

@section('title', __('customers.contact_edit'))

@section('content')
    <h1 class="h4 mb-3">{{ __('customers.contact_edit') }} — {{ $customer->name }}</h1>

    <div class="card shadow-sm" style="max-width: 640px;">
        <div class="card-body">
            <form method="POST" action="{{ route('customers.contacts.update', [$customer, $contact]) }}">
                @csrf
                @method('PUT')
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="type">{{ __('customers.contact_type') }} *</label>
                        <select id="type" name="type" class="form-select" required>
                            @foreach (\App\Modules\Customers\Models\CustomerContact::TYPES as $type)
                                <option value="{{ $type }}" @selected(old('type', $contact->type) === $type)>{{ __('customers.type_'.$type) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="name">{{ __('customers.contact_name') }} *</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $contact->name) }}" class="form-control @error('name') is-invalid @enderror" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="title">{{ __('customers.contact_title') }}</label>
                        <input id="title" type="text" name="title" value="{{ old('title', $contact->title) }}" class="form-control @error('title') is-invalid @enderror">
                        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="email">{{ __('customers.email') }}</label>
                        <input id="email" type="email" name="email" value="{{ old('email', $contact->email) }}" class="form-control @error('email') is-invalid @enderror">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="phone">{{ __('customers.phone') }}</label>
                        <input id="phone" type="text" name="phone" value="{{ old('phone', $contact->phone) }}" class="form-control @error('phone') is-invalid @enderror">
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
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
