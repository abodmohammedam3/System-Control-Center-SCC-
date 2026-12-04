{{-- صفحة الموافقة العامة على التحديث — M9 (خطة التنفيذ §1.3/§4.13): رابط موقّع
     أحادي الاستخدام لجهة اتصال العميل دون حساب دخول. تعرض الإصدار الحالي
     والمستهدف والملاحظات والإلزامية قبل القرار (بنود قبول M9). --}}
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('updates.approval_title') }} — {{ __('common.app_name') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css" rel="stylesheet" integrity="sha384-dpuaG1suU0eT09tx5plTaGMLBsfDLzUCCUXOY2j/LSvXYuG6Bqs43ALlhIqAJVRb" crossorigin="anonymous">
</head>
<body class="bg-light">
<div class="container" style="max-width: 720px;">
    <div class="py-5">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white">
                <h1 class="h5 mb-0">{{ __('updates.approval_title') }}</h1>
            </div>
            <div class="card-body">
                @if (!isset($state))
                    <div class="alert alert-secondary mb-0">{{ __('updates.approval_state_invalid') }}</div>
                @elseif($state === 'invalid')
                    <div class="alert alert-danger mb-0">
                        <strong>{{ __('updates.approval_state_invalid') }}</strong>
                        <p class="mb-0 small">{{ __('updates.approval_state_invalid') }}</p>
                    </div>
                @elseif($state === 'consumed')
                    <div class="alert alert-warning mb-0">
                        <strong>{{ __('updates.approval_state_consumed') }}</strong>
                    </div>
                @elseif($state === 'expired')
                    <div class="alert alert-warning mb-0">
                        <strong>{{ __('updates.approval_state_expired') }}</strong>
                    </div>
                @elseif($state === 'decided')
                    @if ($finalDecision === 'approved')
                        <div class="alert alert-success mb-0">
                            <strong>{{ __('updates.approval_done_approved') }}</strong>
                        </div>
                    @else
                        <div class="alert alert-secondary mb-0">
                            <strong>{{ __('updates.approval_done_rejected') }}</strong>
                        </div>
                    @endif
                    <dl class="row mt-3 mb-0">
                        <dt class="col-sm-4">{{ __('updates.select_installation') }}</dt>
                        <dd class="col-sm-8">{{ $approval->installation->name }} ({{ $approval->installation->uid }})</dd>
                        <dt class="col-sm-4">{{ __('updates.fields.target_version') }}</dt>
                        <dd class="col-sm-8 font-monospace">{{ $approval->release?->version }}</dd>
                    </dl>
                @elseif($state === 'decide')
                    <h2 class="h6 text-muted">{{ __('updates.approval_request') }}</h2>
                    <dl class="row">
                        <dt class="col-sm-4">{{ __('updates.select_installation') }}</dt>
                        <dd class="col-sm-8">
                            {{ $approval->installation->name }}
                            <span class="text-muted small">({{ $approval->installation->uid }})</span><br>
                            <span class="text-muted small">{{ __('support.customer') }}: {{ $approval->installation->customer?->name }} — {{ __('support.product') }}: {{ $approval->installation->product?->name }}</span>
                        </dd>
                        <dt class="col-sm-4">{{ __('updates.fields.component') }}</dt>
                        <dd class="col-sm-8">{{ $approval->release?->component?->name }}</dd>
                        <dt class="col-sm-4">{{ __('updates.fields.current_version') }}</dt>
                        <dd class="col-sm-8 font-monospace">{{ $approval->release?->component?->current_version ?? '—' }}</dd>
                        <dt class="col-sm-4">{{ __('updates.fields.target_version') }}</dt>
                        <dd class="col-sm-8 font-monospace fw-bold">{{ $approval->release?->version }}</dd>
                        <dt class="col-sm-4">{{ __('releases.fields.channel') }}</dt>
                        <dd class="col-sm-8">{{ __('releases.channel_'.$approval->release?->channel) }}</dd>
                        <dt class="col-sm-4">{{ __('releases.fields.is_mandatory') }}</dt>
                        <dd class="col-sm-8">
                            @if ($approval->release?->isEffectivelyMandatory())
                                <span class="badge bg-danger">{{ __('updates.is_mandatory') }}</span>
                            @else
                                <span class="text-muted">{{ __('updates.optional') }}</span>
                            @endif
                        </dd>
                        <dt class="col-sm-4">{{ __('releases.fields.notes') }}</dt>
                        <dd class="col-sm-8" style="white-space: pre-wrap;">{{ $approval->release?->notes ?? '—' }}</dd>
                        <dt class="col-sm-4">{{ __('updates.approval_deadline_line') }}</dt>
                        <dd class="col-sm-8">{{ \App\Support\Display::datetime($approval->approval_deadline_at) }}</dd>
                    </dl>

                    <div class="alert alert-info small">{{ __('updates.approval_single_use') }}</div>

                    <form method="POST" action="{{ $decideUrl }}">
                        @csrf
                        <div class="d-flex gap-2">
                            <button type="submit" name="decision" value="approve"
                                    class="btn btn-success flex-fill"
                                    onclick="return confirm('{{ __('updates.confirm_approve') }}')">
                                {{ __('updates.approve') }}
                            </button>
                            <button type="submit" name="decision" value="reject"
                                    class="btn btn-outline-danger flex-fill"
                                    onclick="return confirm('{{ __('updates.confirm_reject') }}')">
                                {{ __('updates.reject') }}
                            </button>
                        </div>
                    </form>
                @endif
            </div>
            <div class="card-footer bg-white text-center small text-muted">
                {{ __('common.app_name') }}
            </div>
        </div>
    </div>
</div>
</body>
</html>
