@extends('layouts.admin')

@section('title', __('licensing.subscription_title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-1">{{ __('licensing.subscription_title') }}</h1>
            <p class="text-muted small mb-0">{{ __('licensing.subscription_subtitle') }}</p>
        </div>
    </div>

    <form method="GET" action="{{ route('subscriptions.index') }}" class="row g-2 mb-3">
        <div class="col-md-4 col-lg-3">
            <select name="status" class="form-select">
                <option value="">{{ __('common.all') }}</option>
                @foreach (\App\Modules\Subscriptions\Models\Subscription::STATUSES as $s)
                    <option value="{{ $s }}" @selected($filterStatus === $s)>{{ __('licensing.subscription_'.$s) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-secondary">{{ __('common.filter') }}</button>
        </div>
    </form>

    @if ($subscriptions->isEmpty())
        <div class="card shadow-sm"><div class="card-body text-muted">{{ __('licensing.no_subscriptions') }}</div></div>
    @else
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>{{ __('licensing.installation') }}</th>
                            <th>{{ __('licensing.subscription_status') }}</th>
                            <th>{{ __('licensing.period_start') }}</th>
                            <th>{{ __('licensing.period_end') }}</th>
                            <th>{{ __('licensing.linked_license') }}</th>
                            <th>{{ __('licensing.external_ref') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($subscriptions as $subscription)
                            <tr>
                                <td>
                                    <a href="{{ route('installations.show', $subscription->installation) }}" class="text-decoration-none fw-semibold">{{ $subscription->installation->name }}</a>
                                    <div class="text-muted small">{{ $subscription->installation->customer->name }}</div>
                                </td>
                                <td><span class="badge badge-status-{{ $subscription->status }}">{{ __('licensing.subscription_'.$subscription->status) }}</span></td>
                                <td class="small">{{ \App\Support\Display::datetime($subscription->period_start) }}</td>
                                <td class="small">{{ \App\Support\Display::datetime($subscription->period_end) }}</td>
                                <td class="small">
                                    @if ($subscription->license)
                                        <a href="{{ route('licenses.show', $subscription->license) }}"><code class="small-code">{{ $subscription->license->id }}</code></a>
                                    @else
                                        {{ __('licensing.none') }}
                                    @endif
                                </td>
                                <td class="small">{{ $subscription->external_ref ?? __('licensing.none') }}</td>
                                <td><a href="{{ route('subscriptions.show', $subscription) }}" class="btn btn-sm btn-outline-primary">{{ __('common.details') }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $subscriptions->links() }}</div>
    @endif
@endsection
