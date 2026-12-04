@extends('layouts.admin')

@section('title', __('billing.plan_title').' — '.$plan->name)

@section('content')
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-1">{{ $plan->name }}</h1>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge badge-status-{{ $plan->status }}">{{ __('billing.plan_'.$plan->status) }}</span>
                <code class="small-code">{{ $plan->code }}</code>
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('billing.plans.update')
                @if (in_array($plan->status, ['draft', 'active']))
                    <a href="{{ route('billing.plans.edit', $plan) }}" class="btn btn-outline-primary">{{ __('billing.edit_plan') }}</a>
                @endif
            @endcan
            @can('billing.plans.archive')
                @if ($plan->status === 'draft')
                    <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#modal-plan-activate">{{ __('billing.activate_plan') }}</button>
                @endif
                @if (in_array($plan->status, ['draft', 'active']))
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modal-plan-retire">{{ __('billing.retire_plan') }}</button>
                @endif
            @endcan
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('common.details') }}</div>
                <ul class="list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('billing.unit_price') }}</span><strong>{{ number_format((float) $plan->unit_price, 2) }} {{ $plan->currency }}</strong></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('billing.billing_period') }}</span><span>{{ __('billing.period_'.$plan->billing_period) }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>المنتج</span>
                        <span>
                            @if ($plan->product)
                                <a href="{{ route('products.show', $plan->product) }}">{{ $plan->product->name }}</a>
                            @else
                                {{ __('billing.none') }}
                            @endif
                        </span>
                    </li>
                    @if ($plan->description)
                        <li class="list-group-item"><span class="text-muted small">الوصف:</span><br>{{ $plan->description }}</li>
                    @endif
                    @if ($plan->notes)
                        <li class="list-group-item"><span class="text-muted small">ملاحظات:</span><br>{{ $plan->notes }}</li>
                    @endif
                </ul>
            </div>
        </div>
    </div>

    @can('billing.plans.archive')
        @if (in_array($plan->status, ['draft', 'active']))
            <div class="modal fade" id="modal-plan-activate" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('billing.plans.status', $plan) }}">
                            @csrf
                            <input type="hidden" name="status" value="active">
                            <div class="modal-header"><h5 class="modal-title">{{ __('billing.activate_plan') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <label class="form-label">السبب *</label>
                                <textarea name="reason" rows="3" class="form-control" required minlength="3"></textarea>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إلغاء</button>
                                <button type="submit" class="btn btn-success">{{ __('billing.activate_plan') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <div class="modal fade" id="modal-plan-retire" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('billing.plans.status', $plan) }}">
                            @csrf
                            <input type="hidden" name="status" value="retired">
                            <div class="modal-header"><h5 class="modal-title">{{ __('billing.retire_plan') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <div class="alert alert-warning small">التقاعد نهائي ولا يمكن الرجوع منه — لا يمس البنود الصادرة سابقاً.</div>
                                <label class="form-label">السبب *</label>
                                <textarea name="reason" rows="3" class="form-control" required minlength="3"></textarea>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إلغاء</button>
                                <button type="submit" class="btn btn-danger">{{ __('billing.retire_plan') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    @endcan
@endsection
