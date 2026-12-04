@extends('layouts.admin')

@section('title', __('billing.plan_title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-1">{{ __('billing.plan_title') }}</h1>
            <p class="text-muted small mb-0">{{ __('billing.plan_subtitle') }}</p>
        </div>
        @can('billing.plans.create')
            <a href="{{ route('billing.plans.create') }}" class="btn btn-primary">{{ __('billing.create_plan') }}</a>
        @endcan
    </div>

    <form method="GET" action="{{ route('billing.plans.index') }}" class="row g-2 mb-3">
        <div class="col-md-4 col-lg-3">
            <select name="status" class="form-select">
                <option value="">{{ __('common.all') }}</option>
                @foreach (\App\Modules\Billing\Models\ServicePlan::STATUSES as $s)
                    <option value="{{ $s }}" @selected($filterStatus === $s)>{{ __('billing.plan_'.$s) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4 col-lg-3">
            <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="{{ __('billing.plan_code') }} / {{ __('billing.plan_name') }}">
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-secondary">{{ __('common.filter') }}</button>
        </div>
    </form>

    @if ($plans->isEmpty())
        <div class="card shadow-sm"><div class="card-body text-muted">{{ __('billing.no_plans') }}</div></div>
    @else
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>{{ __('billing.plan_code') }}</th>
                            <th>{{ __('billing.plan_name') }}</th>
                            <th>{{ __('billing.unit_price') }}</th>
                            <th>{{ __('billing.billing_period') }}</th>
                            <th>{{ __('billing.plan_status') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($plans as $plan)
                            <tr>
                                <td><code class="small-code">{{ $plan->code }}</code></td>
                                <td>
                                    <a href="{{ route('billing.plans.show', $plan) }}" class="text-decoration-none fw-semibold">{{ $plan->name }}</a>
                                    @if ($plan->product)
                                        <div class="text-muted small">{{ $plan->product->name }}</div>
                                    @endif
                                </td>
                                <td class="small">{{ number_format((float) $plan->unit_price, 2) }} {{ $plan->currency }}</td>
                                <td class="small">{{ __('billing.period_'.$plan->billing_period) }}</td>
                                <td><span class="badge badge-status-{{ $plan->status }}">{{ __('billing.plan_'.$plan->status) }}</span></td>
                                <td class="text-end"><a href="{{ route('billing.plans.show', $plan) }}" class="btn btn-sm btn-outline-secondary">{{ __('common.details') }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $plans->links() }}</div>
    @endif
@endsection
