@extends('layouts.admin')

@section('title', __('updates.title').' — '.$approval->release?->version)

@section('content')
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-0">
                {{ $approval->installation?->name }} — {{ $approval->release?->version }}
                <span class="badge ms-2 @if($approval->status === 'approved') bg-success @elseif($approval->status === 'pending') bg-warning text-dark @elseif($approval->status === 'rejected') bg-danger @else bg-secondary @endif">{{ __('updates.status_'.$approval->status) }}</span>
            </h1>
            <p class="text-muted small mb-0">{{ $approval->installation?->customer?->name }} / {{ $approval->installation?->product?->name }} — {{ $approval->installation?->uid }}</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('updates.index') }}" class="btn btn-outline-secondary">{{ __('updates.back_to_updates') }}</a>
            @can('updates.request')
                @if ($approval->status === 'pending')
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancelModal">{{ __('updates.cancel_approval') }}</button>
                @endif
            @endcan
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-7">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">{{ __('updates.fields.release') }}</dt>
                        <dd class="col-sm-8">
                            <span class="font-monospace fw-bold">{{ $approval->release?->version }}</span>
                            <span class="text-muted small">({{ $approval->release?->component?->name }} — {{ __('releases.channel_'.$approval->release?->channel) }})</span>
                        </dd>
                        <dt class="col-sm-4">{{ __('updates.fields.current_version') }}</dt>
                        <dd class="col-sm-8 font-monospace">{{ $deployment?->version ?? '—' }}</dd>
                        <dt class="col-sm-4">{{ __('updates.fields.target_version') }}</dt>
                        <dd class="col-sm-8 font-monospace">{{ $approval->release?->version }}</dd>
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
                        <dt class="col-sm-4">{{ __('updates.fields.requested_by') }}</dt>
                        <dd class="col-sm-8">{{ $approval->requester?->name }}</dd>
                        <dt class="col-sm-4">{{ __('updates.fields.deadline') }}</dt>
                        <dd class="col-sm-8">{{ \App\Support\Display::datetime($approval->approval_deadline_at) ?? '—' }}</dd>
                        @if ($approval->approved_at !== null)
                            <dt class="col-sm-4">{{ __('updates.fields.approved_at') }}</dt>
                            <dd class="col-sm-8">{{ \App\Support\Display::datetime($approval->approved_at) }} — {{ __('updates.fields.approved_via') }}: {{ $approval->approved_via }}</dd>
                        @endif
                        @if ($approval->consumed_at !== null)
                            <dt class="col-sm-4">{{ __('updates.fields.consumed_at') }}</dt>
                            <dd class="col-sm-8">{{ \App\Support\Display::datetime($approval->consumed_at) }}</dd>
                        @endif
                        @if ($approval->status === 'cancelled')
                            <dt class="col-sm-4">{{ __('updates.fields.cancel_reason') }}</dt>
                            <dd class="col-sm-8">{{ $approval->cancel_reason }} — {{ $approval->canceller?->name }}</dd>
                        @endif
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-md-5">
            <div class="card shadow-sm h-100 border-start border-primary border-3">
                <div class="card-body">
                    <div class="text-muted small mb-2">{{ __('updates.silent_install_notice') }}</div>
                    <div class="small">
                        سلسلة الإثبات: قرار العميل عبر رابط موقّع أحادي الاستخدام → تسجيل القرار في Audit → تقارير البدء/النجاح/الفشل من القناة المصادقة → تحديث إصدار النشر عند النجاح حصراً.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <h2 class="h5">{{ __('updates.reports') }}</h2>
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>{{ __('updates.fields.reported_at') }}</th>
                        <th>{{ __('updates.fields.from_release') }}</th>
                        <th>{{ __('updates.fields.to_release') }}</th>
                        <th>{{ __('updates.fields.status') }}</th>
                        <th>{{ __('updates.fields.error_summary') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($reports as $report)
                        <tr>
                            <td class="small text-muted">{{ \App\Support\Display::datetime($report->reported_at) }}</td>
                            <td class="font-monospace">{{ $report->fromRelease?->version ?? '—' }}</td>
                            <td class="font-monospace">{{ $report->toRelease?->version ?? '—' }}</td>
                            <td>
                                <span class="badge @if($report->status === 'succeeded') bg-success @elseif($report->status === 'failed') bg-danger @else bg-info @endif">{{ __('updates.report_'.$report->status) }}</span>
                            </td>
                            <td class="small text-break">{{ $report->error_summary ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">—</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @can('updates.request')
        @if ($approval->status === 'pending')
            <div class="modal fade" id="cancelModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <form method="POST" action="{{ route('updates.approvals.cancel', $approval) }}" class="modal-content">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title">{{ __('updates.cancel_approval') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <label class="form-label" for="reason">{{ __('updates.reason') }} *</label>
                            <textarea name="reason" id="reason" rows="3" class="form-control" required></textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إغلاق</button>
                            <button type="submit" class="btn btn-danger">{{ __('updates.cancel') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endcan
@endsection
