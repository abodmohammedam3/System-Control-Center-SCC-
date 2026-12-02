@extends('layouts.admin')

@section('title', __('licensing.title'))

@php
    $transitions = \App\Modules\Licensing\Models\License::TRANSITIONS[$license->status];
@endphp

@section('content')
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-1">{{ __('licensing.title') }} — {{ $license->installation->name }}</h1>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge badge-status-{{ $license->status }}">{{ __('licensing.status_'.$license->status) }}</span>
                <code class="small-code">{{ $license->id }}</code>
                <span class="badge bg-secondary">v{{ $license->version }}</span>
                @if ($license->last_issued_token_kid)
                    <code class="small-code">{{ __('licensing.kid') }}: {{ $license->last_issued_token_kid }}</code>
                @endif
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('licenses.issue')
                @if (in_array('active', $transitions, true))
                    <form method="POST" action="{{ route('licenses.activate', $license) }}" onsubmit="return confirm('{{ __('common.confirm') }}؟')">
                        @csrf
                        <button type="submit" class="btn btn-success">{{ __('licensing.activate') }}</button>
                    </form>
                @endif
            @endcan
            @can('licenses.manage')
                @if (in_array('active', $transitions, true) && $license->status !== 'active')
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modal-renew">{{ __('licensing.renew') }}</button>
                @endif
                @if (in_array($license->status, ['active', 'grace'], true))
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modal-extend">{{ __('licensing.extend') }}</button>
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modal-suspend">{{ __('licensing.suspend') }}</button>
                @endif
                @if ($license->status === 'suspended')
                    <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#modal-resume">{{ __('licensing.resume') }}</button>
                @endif
                @if (in_array('revoked', $transitions, true))
                    <button type="button" class="btn btn-outline-dark" data-bs-toggle="modal" data-bs-target="#modal-revoke">{{ __('licensing.revoke') }}</button>
                @endif
                <form method="POST" action="{{ route('licenses.evaluate', $license) }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-secondary">{{ __('licensing.evaluate') }}</button>
                </form>
            @endcan
        </div>
    </div>

    @if (session('verify_decision'))
        <div class="alert {{ in_array(session('verify_decision'), ['active', 'grace']) ? 'alert-success' : 'alert-warning' }} border-2">
            <h6 class="alert-heading mb-1">{{ __('licensing.verify_decision') }}</h6>
            <p class="mb-1">{{ __('licensing.decision_'.session('verify_decision')) }}</p>
            @if (session('verify_warnings'))
                <ul class="mb-0 small">
                    @foreach (session('verify_warnings') as $w)
                        <li><code class="small-code">{{ $w }}</code></li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    @if (session('license_token'))
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">{{ __('licensing.signed_token') }}</div>
            <div class="card-body">
                <code class="small-code d-block" style="white-space: pre-wrap;">{{ session('license_token') }}</code>
            </div>
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('licensing.period') }}</div>
                <ul class="list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('licensing.installation') }}</span><a href="{{ route('installations.show', $license->installation) }}">{{ $license->installation->name }} <code class="small-code">{{ $license->installation->uid }}</code></a></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('licensing.starts_at') }}</span><span>{{ \App\Support\Display::datetime($license->starts_at) }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('licensing.ends_at') }}</span><span>{{ \App\Support\Display::datetime($license->ends_at) }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('licensing.grace_period_days') }}</span><span>{{ $license->grace_period_days }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('licensing.grace_ends_at') }}</span><span>{{ \App\Support\Display::datetime($license->graceEndsAt()) }}</span></li>
                    @if ($license->activated_at)
                        <li class="list-group-item d-flex justify-content-between"><span>{{ __('licensing.activated_at_x') }}</span><span>{{ \App\Support\Display::datetime($license->activated_at) }}</span></li>
                    @endif
                    @if ($license->status === 'suspended')
                        <li class="list-group-item"><span class="text-muted small">{{ __('licensing.reason') }}:</span><br>{{ $license->suspend_reason }}</li>
                    @endif
                    @if ($license->status === 'revoked')
                        <li class="list-group-item"><span class="text-muted small">{{ __('licensing.reason') }}:</span><br>{{ $license->revoked_reason }}</li>
                    @endif
                </ul>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('licensing.limits') }} — {{ __('licensing.features_snapshot') }}</div>
                <ul class="list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('licensing.max_devices') }}</span><span>{{ $license->limits['max_devices'] ?? __('licensing.none') }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('licensing.max_users') }}</span><span>{{ $license->limits['max_users'] ?? __('licensing.none') }}</span></li>
                    @if ($license->features)
                        <li class="list-group-item">
                            <span class="text-muted small">{{ __('licensing.features_snapshot') }}:</span>
                            <div class="mt-1">
                                @foreach ($license->features as $featureKey)
                                    <span class="badge bg-success-subtle text-success border">{{ $featureKey }}</span>
                                @endforeach
                            </div>
                        </li>
                    @else
                        <li class="list-group-item text-muted">{{ __('licensing.features_snapshot') }}: {{ __('licensing.none') }}</li>
                    @endif
                    @if ($license->notes)
                        <li class="list-group-item"><span class="text-muted small">{{ __('licensing.notes') }}:</span><br>{{ $license->notes }}</li>
                    @endif
                </ul>
            </div>
        </div>
    </div>

    <div class="d-flex gap-2 mb-3">
        <form method="POST" action="{{ route('licenses.verify', $license) }}">
            @csrf
            <button type="submit" class="btn btn-outline-info">{{ __('licensing.verify') }}</button>
        </form>
        @if ($license->signed_token)
            <form method="POST" action="{{ route('licenses.token', $license) }}">
                @csrf
                <button type="submit" class="btn btn-outline-secondary">{{ __('licensing.show_token') }}</button>
            </form>
        @endif
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white fw-semibold">{{ __('licensing.events') }}</div>
        @if ($events->isEmpty())
            <div class="card-body text-muted">{{ __('licensing.no_events') }}</div>
        @else
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>{{ __('licensing.event_type') }}</th>
                            <th>{{ __('licensing.event_at') }}</th>
                            <th>{{ __('licensing.event_actor') }}</th>
                            <th>التفاصيل</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($events as $event)
                            <tr>
                                <td>
                                    <span class="badge {{ in_array($event->type, ['status_rejected', 'revoked', 'expired']) ? 'bg-danger-subtle text-danger' : 'bg-secondary-subtle text-secondary' }}">
                                        {{ $event->type }}
                                    </span>
                                </td>
                                <td class="small">{{ \App\Support\Display::datetime($event->occurred_at) }}</td>
                                <td class="small">{{ $event->actor?->name ?? ($event->actor_type === 'system' ? 'النظام' : '—') }}</td>
                                <td class="small"><code class="small-code">{{ json_encode($event->payload, JSON_UNESCAPED_UNICODE) }}</code></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- نماذج الإجراءات --}}
    @can('licenses.manage')
        @if (in_array('active', $transitions, true) && $license->status !== 'active')
            <div class="modal fade" id="modal-renew" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('licenses.renew', $license) }}">
                            @csrf
                            <div class="modal-header"><h5 class="modal-title">{{ __('licensing.renew') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <label class="form-label">{{ __('licensing.duration_days') }} *</label>
                                <input type="number" name="duration_days" min="1" max="3650" value="365" class="form-control" required>
                                <label class="form-label mt-2">{{ __('licensing.reason') }}</label>
                                <input type="text" name="reason" class="form-control">
                                <div class="form-text mt-2">الفترة الجديدة تبدأ من نهاية الفترة الحالية. من حالة منتهٍ يعود الترخيص نشطًا.</div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إلغاء</button>
                                <button type="submit" class="btn btn-primary">{{ __('licensing.renew') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
        @if (in_array($license->status, ['active', 'grace'], true))
            <div class="modal fade" id="modal-extend" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('licenses.extend', $license) }}">
                            @csrf
                            <div class="modal-header"><h5 class="modal-title">{{ __('licensing.extend') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <label class="form-label">{{ __('licensing.duration_days') }} *</label>
                                <input type="number" name="duration_days" min="1" max="3650" value="90" class="form-control" required>
                                <label class="form-label mt-2">{{ __('licensing.reason') }}</label>
                                <input type="text" name="reason" class="form-control">
                                <div class="form-text mt-2">تمديد داخل السماح يعيد الترخيص إلى نشط.</div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إلغاء</button>
                                <button type="submit" class="btn btn-primary">{{ __('licensing.extend') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <div class="modal fade" id="modal-suspend" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('licenses.suspend', $license) }}">
                            @csrf
                            <div class="modal-header"><h5 class="modal-title">{{ __('licensing.suspend') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <label class="form-label">{{ __('licensing.reason') }} *</label>
                                <textarea name="reason" rows="3" class="form-control" required minlength="3"></textarea>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إلغاء</button>
                                <button type="submit" class="btn btn-danger">{{ __('licensing.suspend') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
        @if ($license->status === 'suspended')
            <div class="modal fade" id="modal-resume" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('licenses.resume', $license) }}">
                            @csrf
                            <div class="modal-header"><h5 class="modal-title">{{ __('licensing.resume') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <label class="form-label">{{ __('licensing.reason') }}</label>
                                <input type="text" name="reason" class="form-control">
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إلغاء</button>
                                <button type="submit" class="btn btn-success">{{ __('licensing.resume') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
        @if (in_array('revoked', $transitions, true))
            <div class="modal fade" id="modal-revoke" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('licenses.revoke', $license) }}">
                            @csrf
                            <div class="modal-header"><h5 class="modal-title">{{ __('licensing.revoke') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <div class="alert alert-danger small">الإبطال نهائي ولا يمكن التراجع عنه.</div>
                                <label class="form-label">{{ __('licensing.reason') }} *</label>
                                <textarea name="reason" rows="3" class="form-control" required minlength="3"></textarea>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إلغاء</button>
                                <button type="submit" class="btn btn-dark">{{ __('licensing.revoke') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    @endcan
@endsection
