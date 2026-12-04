@extends('layouts.admin')

@section('title', __('billing.create_plan'))

@section('content')
    <h1 class="h4 mb-3">{{ __('billing.create_plan') }}</h1>

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="POST" action="{{ route('billing.plans.store') }}" class="row g-3">
                @csrf
                <div class="col-md-4">
                    <label class="form-label">{{ __('billing.plan_code') }} *</label>
                    <input type="text" name="code" value="{{ old('code') }}" class="form-control @error('code') is-invalid @enderror" required pattern="[A-Za-z0-9_-]+">
                    @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-8">
                    <label class="form-label">{{ __('billing.plan_name') }} *</label>
                    <input type="text" name="name" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ __('billing.unit_price') }} *</label>
                    <input type="number" step="0.01" min="0" name="unit_price" value="{{ old('unit_price') }}" class="form-control @error('unit_price') is-invalid @enderror" required>
                    @error('unit_price')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ __('billing.currency') }}</label>
                    <input type="text" name="currency" value="{{ old('currency') }}" class="form-control @error('currency') is-invalid @enderror" maxlength="3" placeholder="SAR">
                    @error('currency')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ __('billing.billing_period') }} *</label>
                    <select name="billing_period" class="form-select">
                        @foreach (\App\Modules\Billing\Models\ServicePlan::BILLING_PERIODS as $p)
                            <option value="{{ $p }}" @selected(old('billing_period') === $p)>{{ __('billing.period_'.$p) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ __('products.fields.product') ?? 'المنتج' }}</label>
                    <select name="product_id" class="form-select">
                        <option value="">{{ __('billing.none') }}</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected(old('product_id') === $product->id)>{{ $product->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">{{ __('billing.plan_name') }} — {{ __('licensing.notes') }}</label>
                    <textarea name="notes" rows="1" class="form-control">{{ old('notes') }}</textarea>
                </div>
                <div class="col-12">
                    <label class="form-label">{{ __('customers.fields.description') ?? 'الوصف' }}</label>
                    <textarea name="description" rows="2" class="form-control">{{ old('description') }}</textarea>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">{{ __('common.save') }}</button>
                    <a href="{{ route('billing.plans.index') }}" class="btn btn-outline-secondary">إلغاء</a>
                </div>
            </form>
        </div>
    </div>
@endsection
