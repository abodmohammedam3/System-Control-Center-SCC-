@extends('layouts.admin')

@section('title', __('billing.edit_plan'))

@section('content')
    <h1 class="h4 mb-3">{{ __('billing.edit_plan') }} — {{ $plan->name }}</h1>

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="POST" action="{{ route('billing.plans.update', $plan) }}" class="row g-3">
                @csrf
                @method('PUT')
                <div class="col-md-4">
                    <label class="form-label">{{ __('billing.plan_code') }}</label>
                    <input type="text" value="{{ $plan->code }}" class="form-control" disabled>
                    <div class="form-text">الرمز ثابت بعد الإنشاء.</div>
                </div>
                <div class="col-md-8">
                    <label class="form-label">{{ __('billing.plan_name') }} *</label>
                    <input type="text" name="name" value="{{ old('name', $plan->name) }}" class="form-control @error('name') is-invalid @enderror" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ __('billing.unit_price') }} *</label>
                    <input type="number" step="0.01" min="0" name="unit_price" value="{{ old('unit_price', $plan->unit_price) }}" class="form-control @error('unit_price') is-invalid @enderror" required>
                    @error('unit_price')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">لقطة السعر تُحفظ عند إنشاء بند الفاتورة — التعديل لا يمس البنود الصادرة.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ __('billing.currency') }}</label>
                    <input type="text" name="currency" value="{{ old('currency', $plan->currency) }}" class="form-control" maxlength="3">
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ __('billing.billing_period') }} *</label>
                    <select name="billing_period" class="form-select">
                        @foreach (\App\Modules\Billing\Models\ServicePlan::BILLING_PERIODS as $p)
                            <option value="{{ $p }}" @selected(old('billing_period', $plan->billing_period) === $p)>{{ __('billing.period_'.$p) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">المنتج</label>
                    <select name="product_id" class="form-select">
                        <option value="">{{ __('billing.none') }}</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected(old('product_id', $plan->product_id) === $product->id)>{{ $product->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label">الوصف</label>
                    <textarea name="description" rows="2" class="form-control">{{ old('description', $plan->description) }}</textarea>
                </div>
                <div class="col-12">
                    <label class="form-label">ملاحظات</label>
                    <textarea name="notes" rows="1" class="form-control">{{ old('notes', $plan->notes) }}</textarea>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">{{ __('common.save') }}</button>
                    <a href="{{ route('billing.plans.show', $plan) }}" class="btn btn-outline-secondary">إلغاء</a>
                </div>
            </form>
        </div>
    </div>
@endsection
