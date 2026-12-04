{{-- صفحة الموافقة العامة — M8 (مواصفات البناء §7.6): رابط موقّع أحادي الاستخدام
     لجهة اتصال العميل دون حساب دخول. تعرض الصلاحيات والمدة والسبب قبل القرار. --}}
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('support.approval_title') }} — {{ __('common.app_name') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css" rel="stylesheet" integrity="sha384-dpuaG1suU0eT09tx5plTaGMLBsfDLzUCCUXOY2j/LSvXYuG6Bqs43ALlhIqAJVRb" crossorigin="anonymous">
</head>
<body class="bg-light">
<div class="container" style="max-width: 720px;">
    <div class="py-5">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white">
                <h1 class="h5 mb-0">{{ __('support.approval_title') }}</h1>
            </div>
            <div class="card-body">
                @if (!isset($state))
                    <div class="alert alert-secondary mb-0">{{ __('support.approval_not_found_body') }}</div>
                @elseif($state === 'invalid')
                    <div class="alert alert-danger mb-0">
                        <strong>{{ __('support.approval_state_invalid') }}</strong>
                        <p class="mb-0 small">{{ __('support.approval_not_found_body') }}</p>
                    </div>
                @elseif($state === 'consumed')
                    <div class="alert alert-warning mb-0">
                        <strong>{{ __('support.approval_state_consumed') }}</strong>
                    </div>
                @elseif($state === 'expired')
                    <div class="alert alert-warning mb-0">
                        <strong>{{ __('support.approval_state_expired') }}</strong>
                    </div>
                @elseif($state === 'decided')
                    @if ($finalDecision === 'approved')
                        <div class="alert alert-success mb-0">
                            <strong>{{ __('support.approval_done_approved') }}</strong>
                        </div>
                    @else
                        <div class="alert alert-secondary mb-0">
                            <strong>{{ __('support.approval_done_rejected') }}</strong>
                        </div>
                    @endif
                    <dl class="row mt-3 mb-0">
                        <dt class="col-sm-4">{{ __('support.installation') }}</dt>
                        <dd class="col-sm-8">{{ $session->installation->name }} ({{ $session->installation->uid }})</dd>
                        <dt class="col-sm-4">{{ __('support.agent') }}</dt>
                        <dd class="col-sm-8">{{ $session->agent?->name }}</dd>
                    </dl>
                @elseif($state === 'decide')
                    <h2 class="h6 text-muted">{{ __('support.approval_request') }}</h2>
                    <dl class="row">
                        <dt class="col-sm-4">{{ __('support.installation') }}</dt>
                        <dd class="col-sm-8">
                            {{ $session->installation->name }}
                            <span class="text-muted small">({{ $session->installation->uid }})</span><br>
                            <span class="text-muted small">{{ __('support.customer') }}: {{ $session->installation->customer?->name }} — {{ __('support.product') }}: {{ $session->installation->product?->name }}</span>
                        </dd>
                        <dt class="col-sm-4">{{ __('support.approval_agent_line', ['name' => '']) }}</dt>
                        <dd class="col-sm-8">{{ $session->agent?->name }}</dd>
                        <dt class="col-sm-4">{{ __('support.approval_duration_line', ['min' => '']) }}</dt>
                        <dd class="col-sm-8">{{ $session->requested_duration_min }}</dd>
                        <dt class="col-sm-4">{{ __('support.approval_scopes_line') }}</dt>
                        <dd class="col-sm-8">
                            @foreach ($session->scopes as $scope)
                                <span class="badge bg-info-subtle text-info border mb-1">{{ __('support.scope_'.$scope) }}</span>
                                <code class="small text-muted">{{ $scope }}</code>
                            @endforeach
                        </dd>
                        <dt class="col-sm-4">{{ __('support.approval_reason_line') }}</dt>
                        <dd class="col-sm-8" style="white-space: pre-wrap;">{{ $session->reason }}</dd>
                        <dt class="col-sm-4">{{ __('support.approval_deadline_line', ['deadline' => '']) }}</dt>
                        <dd class="col-sm-8">{{ \App\Support\Display::datetime($session->approval_deadline_at) }}</dd>
                    </dl>

                    <div class="alert alert-info small">{{ __('support.approval_single_use') }}</div>

                    <form method="POST" action="{{ $decideUrl }}">
                        @csrf
                        <div class="d-flex gap-2">
                            <button type="submit" name="decision" value="approve" class="btn btn-success"
                                onclick="return confirm('{{ __('support.approval_single_use') }}')">
                                {{ __('support.approval_approve') }}
                            </button>
                            <button type="submit" name="decision" value="reject" class="btn btn-outline-danger">
                                {{ __('support.approval_reject') }}
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
</body>
</html>
