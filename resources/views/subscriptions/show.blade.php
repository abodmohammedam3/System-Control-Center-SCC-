@extends('layouts.admin')

@section('title', __('licensing.subscription_title'))

@php
    $transitions = \App\Modules\Subscriptions\Models\Subscription::TRANSITIONS[$subscription->status];
@endphp

@section('content')
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-1">{{ __('licensing.subscription_title') }} — {{ $subscription->installation->name }}</h1>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge badge-status-{{ $subscription->status }}">{{ __('licensing.subscription_'.$subscription->status) }}</span>
                <code class="small-code">{{ $subscription->id }}</code>
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('subscriptions.manage')
                @if ($subscription->status === 'active')
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modal-sub-renew">{{ __('licensing.renew_subscription') }}</button>
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modal-sub-cancel">{{ __('licensing.cancel_subscription') }}</button>
                    <form method="POST" action="{{ route('subscriptions.evaluate', $subscription) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary">{{ __('licensing.evaluate') }}</button>
                    </form>
                @endif
            @endcan
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('licensing.period') }}</div>
                <ul class="list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('licensing.installation') }}</span><a href="{{ route('installations.show', $subscription->installation) }}">{{ $subscription->installation->name }}</a></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('licensing.period_start') }}</span><span>{{ \App\Support\Display::datetime($subscription->period_start) }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('licensing.period_end') }}</span><span>{{ \App\Support\Display::datetime($subscription->period_end) }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('licensing.linked_license') }}</span>
                        <span>
                            @if ($subscription->license)
                                <a href="{{ route('licenses.show', $subscription->license) }}"><code class="small-code">{{ $subscription->license->id }}</code></a>
                            @else
                                {{ __('licensing.none') }}
                            @endif
                        </span>
                    </li>
                    @if ($subscription->external_ref)
                        <li class="list-group-item d-flex justify-content-between"><span>{{ __('licensing.external_ref') }}</span><code class="small-code">{{ $subscription->external_ref }}</code></li>
                    @endif
                    @if ($subscription->notes)
                        <li class="list-group-item"><span class="text-muted small">{{ __('licensing.notes') }}:</span><br>{{ $subscription->notes }}</li>
                    @endif
                </ul>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('licensing.subscription_events') }}</div>
                @if ($events->isEmpty())
                    <div class="card-body text-muted">{{ __('licensing.no_events') }}</div>
                @else
                    <ul class="list-group list-group-flush">
                        @foreach ($events as $event)
                            <li class="list-group-item d-flex justify-content-between align-items-start gap-2">
                                <span class="badge bg-secondary-subtle text-secondary mt-1">{{ $event->type }}</span>
                                <span class="small flex-grow-1 text-start">
                                    {{ \App\Support\Display::datetime($event->occurred_at) }}
                                    — {{ $event->actor?->name ?? ($event->actor_type === 'system' ? 'النظام' : '—') }}
                                    <br><code class="small-code">{{ json_encode($event->payload, JSON_UNESCAPED_UNICODE) }}</code>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>

    @can('subscriptions.manage')
        @if ($subscription->status === 'active')
            <div class="modal fade" id="modal-sub-renew" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('subscriptions.renew', $subscription) }}">
                            @csrf
                            <div class="modal-header"><h5 class="modal-title">{{ __('licensing.renew_subscription') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <label class="form-label">{{ __('licensing.duration_days') }} *</label>
                                <input type="number" name="duration_days" min="1" max="3650" value="365" class="form-control" required>
                                <label class="form-label mt-2">{{ __('licensing.external_ref') }}</label>
                                <input type="text" name="external_ref" class="form-control" maxlength="100">
                                <div class="form-text mt-2">تُنشأ فترة خدمة جديدة تبدأ من نهاية الفترة الحالية.</div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إلغاء</button>
                                <button type="submit" class="btn btn-primary">{{ __('licensing.renew_subscription') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <div class="modal fade" id="modal-sub-cancel" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('subscriptions.cancel', $subscription) }}">
                            @csrf
                            <div class="modal-header"><h5 class="modal-title">{{ __('licensing.cancel_subscription') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <label class="form-label">{{ __('licensing.reason') }} *</label>
                                <textarea name="reason" rows="3" class="form-control" required minlength="3"></textarea>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إلغاء</button>
                                <button type="submit" class="btn btn-danger">{{ __('licensing.cancel_subscription') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    @endcan
@endsection
