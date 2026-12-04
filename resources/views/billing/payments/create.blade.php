@extends('layouts.admin')

@section('title', __('billing.record_payment'))

@section('content')
    <h1 class="h4 mb-3">{{ __('billing.record_payment') }}</h1>

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="POST" action="{{ route('billing.payments.store') }}" class="row g-3">
                @csrf
                <div class="col-md-6">
                    <label class="form-label">{{ __('billing.invoice_customer') }} *</label>
                    <select name="customer_id" class="form-select @error('customer_id') is-invalid @enderror" required>
                        <option value="">— اختر العميل —</option>
                        @foreach ($customers as $c)
                            <option value="{{ $c->id }}" @selected(old('customer_id', $customer?->id) === $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                    @error('customer_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label">{{ __('billing.payment_amount') }} *</label>
                    <input type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount') }}" class="form-control @error('amount') is-invalid @enderror" required>
                    @error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label">{{ __('billing.currency') }}</label>
                    <input type="text" name="currency" value="{{ old('currency') }}" class="form-control" maxlength="3" placeholder="افتراضي النظام">
                </div>
                <div class="col-md-3">
                    <label class="form-label">{{ __('billing.payment_method') }} *</label>
                    <select name="method" class="form-select">
                        @foreach ($methods as $m)
                            <option value="{{ $m }}" @selected(old('method', 'bank_transfer') === $m)>{{ __('billing.method_'.$m) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">{{ __('billing.external_ref') }}</label>
                    <input type="text" name="external_ref" value="{{ old('external_ref') }}" class="form-control @error('external_ref') is-invalid @enderror" maxlength="100">
                    <div class="form-text">فريد — منع تكرار الدفع.</div>
                    @error('external_ref')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label">{{ __('billing.paid_at') }}</label>
                    <input type="datetime-local" name="paid_at" value="{{ old('paid_at') }}" class="form-control">
                </div>
                <div class="col-md-3">
                    <label class="form-label">{{ __('licensing.notes') }}</label>
                    <input type="text" name="notes" value="{{ old('notes') }}" class="form-control">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">{{ __('common.save') }}</button>
                    <a href="{{ route('billing.payments.index') }}" class="btn btn-outline-secondary">إلغاء</a>
                </div>
            </form>
        </div>
    </div>
@endsection
