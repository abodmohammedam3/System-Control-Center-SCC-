@extends('layouts.admin')

@section('title', __('support.session_details'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-0">{{ __('support.session_details') }}</h1>
            <p class="text-muted small mb-0">{{ $session->installation?->name }} · {{ $session->installation?->uid }}</p>
        </div>
        <a href="{{ route('support.sessions.index') }}" class="btn btn-outline-secondary">{{ __('support.sessions') }}</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card shadow-sm mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">{{ __('support.session_details') }}</span>
                    <span class="badge @if(in_array($session->status, ['ended', 'rejected', 'expired', 'cancelled', 'terminated'])) bg-secondary @elseif($session->status === 'active') bg-success @elseif($session->status === 'awaiting_approval') bg-warning text-dark @elseif($session->status === 'approved') bg-info @else bg-primary @endif">
                        {{ __('support.status_'.$session->status) }}
                    </span>
                </div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">{{ __('support.installation') }}</dt>
                        <dd class="col-sm-8">
                            {{ $session->installation?->name }}
                            <span class="text-muted small">({{ __('support.customer') }}: {{ $session->installation?->customer?->name }} — {{ __('support.product') }}: {{ $session->installation?->product?->name }})</span>
                        </dd>
                        <dt class="col-sm-4">{{ __('support.agent') }}</dt>
                        <dd class="col-sm-8">{{ $session->agent?->name }}</dd>
                        <dt class="col-sm-4">{{ __('support.requested_by') }}</dt>
                        <dd class="col-sm-8">{{ $session->requester?->name }}</dd>
                        <dt class="col-sm-4">{{ __('support.reason') }}</dt>
                        <dd class="col-sm-8" style="white-space: pre-wrap;">{{ $session->reason }}</dd>
                        <dt class="col-sm-4">{{ __('support.scopes') }}</dt>
                        <dd class="col-sm-8">
                            @foreach ($session->scopes ?? [] as $scope)
                                <span class="badge bg-info-subtle text-info border mb-1">{{ __('support.scope_'.$scope) }}</span>
                            @endforeach
                        </dd>
                        <dt class="col-sm-4">{{ __('support.duration') }}</dt>
                        <dd class="col-sm-8">{{ __('support.duration_min', ['min' => $session->requested_duration_min]) }}</dd>
                        <dt class="col-sm-4">{{ __('support.created_at') }}</dt>
                        <dd class="col-sm-8">{{ \App\Support\Display::datetime($session->created_at) }}</dd>
                        @if ($session->approved_at)
                            <dt class="col-sm-4">{{ __('support.approved_at') }}</dt>
                            <dd class="col-sm-8">
                                {{ \App\Support\Display::datetime($session->approved_at) }}
                                <span class="badge bg-secondary">{{ __('support.via_'.$session->approved_via) }}</span>
                            </dd>
                        @endif
                        @if ($session->approval_deadline_at)
                            <dt class="col-sm-4">{{ __('support.approval_deadline') }}</dt>
                            <dd class="col-sm-8">{{ \App\Support\Display::datetime($session->approval_deadline_at) }}</dd>
                        @endif
                        @if ($session->started_at)
                            <dt class="col-sm-4">{{ __('support.started_at') }}</dt>
                            <dd class="col-sm-8">{{ \App\Support\Display::datetime($session->started_at) }}</dd>
                        @endif
                        @if ($session->expires_at)
                            <dt class="col-sm-4">{{ __('support.expires_at') }}</dt>
                            <dd class="col-sm-8">
                                {{ \App\Support\Display::datetime($session->expires_at) }}
                                @if ($session->status === 'active')
                                    <span class="badge bg-success ms-1">{{ __('support.remaining') }}: {{ $session->remainingSeconds() }}s</span>
                                @endif
                            </dd>
                        @endif
                        @if ($session->ended_at)
                            <dt class="col-sm-4">{{ __('support.ended_at') }}</dt>
                            <dd class="col-sm-8">
                                {{ \App\Support\Display::datetime($session->ended_at) }}
                                @if ($session->ended_reason)
                                    <span class="badge bg-secondary">{{ __('support.end_reason_'.$session->ended_reason) }}</span>
                                @endif
                                @if ($session->ender)
                                    <span class="text-muted small">({{ $session->ender->name }})</span>
                                @endif
                            </dd>
                        @endif
                    </dl>
                </div>
            </div>

            {{-- العمليات — تظهر حسب الحالة والصلاحية خادمياً في المسارات والـ Actions --}}
            <div class="card shadow-sm mb-3">
                <div class="card-header fw-semibold">{{ __('common.actions') }}</div>
                <div class="card-body d-flex flex-wrap gap-2">
                    @if ($session->status === 'approved')
                        @can('support.request')
                            <form method="POST" action="{{ route('support.sessions.start', $session) }}"
                                onsubmit="return confirm('{{ __('support.confirm_start') }}')">
                                @csrf
                                <button type="submit" class="btn btn-success">{{ __('support.start') }}</button>
                            </form>
                        @endcan
                        @can('support.request')
                            <form method="POST" action="{{ route('support.sessions.cancel', $session) }}">
                                @csrf
                                <button type="submit" class="btn btn-outline-danger">{{ __('support.cancel') }}</button>
                            </form>
                        @endcan
                    @endif

                    @if ($session->status === 'awaiting_approval' || $session->status === 'requested')
                        @can('support.request')
                            <form method="POST" action="{{ route('support.sessions.cancel', $session) }}">
                                @csrf
                                <button type="submit" class="btn btn-outline-danger">{{ __('support.cancel') }}</button>
                            </form>
                        @endcan
                    @endif

                    @if ($session->status === 'active')
                        @can('support.request')
                            <form method="POST" action="{{ route('support.sessions.end', $session) }}"
                                onsubmit="return confirm('{{ __('support.confirm_end') }}')">
                                @csrf
                                <button type="submit" class="btn btn-outline-success">{{ __('support.end') }}</button>
                            </form>
                        @endcan
                        @can('support.terminate')
                            <form method="POST" action="{{ route('support.sessions.terminate', $session) }}"
                                onsubmit="return confirm('{{ __('support.confirm_terminate') }}')">
                                @csrf
                                <input type="hidden" name="reason" value="{{ __('support.terminate_reason') }} — {{ $session->installation?->uid }}">
                                <button type="submit" class="btn btn-danger">{{ __('support.terminate') }}</button>
                            </form>
                        @endcan
                    @endif

                    @if (!in_array($session->status, ['approved', 'active', 'awaiting_approval', 'requested']))
                        <span class="text-muted small">—</span>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card shadow-sm mb-3">
                <div class="card-header fw-semibold">{{ __('support.approval_status') }}</div>
                <div class="card-body">
                    @if ($session->status === 'awaiting_approval')
                        <div class="alert alert-warning mb-0 small">{{ __('support.approval_sent_to', ['email' => $session->installation?->customer?->contacts()->whereNotNull('email')->first()?->email ?? '—']) }}</div>
                    @elseif ($session->approved_via === 'preauthorization')
                        <div class="alert alert-info mb-0 small">{{ __('support.authorization_used') }}</div>
                    @elseif (in_array($session->status, ['approved', 'active']))
                        <div class="alert alert-success mb-0 small">{{ __('support.approval_decided') }}</div>
                    @else
                        <div class="alert alert-secondary mb-0 small">
                            {{ __('support.status_'.$session->status) }}
                            @if ($session->ended_reason)
                                — {{ __('support.end_reason_'.$session->ended_reason) }}
                            @endif
                        </div>
                    @endif
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header fw-semibold">{{ __('support.events_log') }}</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>{{ __('support.event_type') }}</th>
                                    <th>{{ __('support.event_occurred_at') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($events as $event)
                                    <tr>
                                        <td>
                                            <code class="small">{{ $event->type }}</code>
                                            <span class="badge bg-light text-dark border small">{{ __('support.scope_'.$event->scope) }}</span>
                                        </td>
                                        <td class="small text-nowrap">{{ \App\Support\Display::datetime($event->occurred_at) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="2" class="text-center text-muted py-3">{{ __('support.no_events') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">{{ __('support.timeline') }}</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>{{ __('support.event_occurred_at') }}</th>
                                    <th>action</th>
                                    <th>{{ __('support.status') }}</th>
                                    <th>actor</th>
                                    <th>ip</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($auditTrail as $entry)
                                    <tr>
                                        <td class="small text-nowrap">{{ \App\Support\Display::datetime($entry->occurred_at) }}</td>
                                        <td><code class="small">{{ $entry->action }}</code></td>
                                        <td class="small">{{ data_get($entry->new_values, 'status', '—') }}</td>
                                        <td class="small">{{ $entry->actor_type }}@if($entry->actor_id) #{{ $entry->actor_id }} @endif</td>
                                        <td class="small">{{ $entry->ip ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted py-3">{{ __('support.no_audit') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
