@extends('layouts.admin')

@section('title', __('updates.title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-0">{{ __('updates.title') }}</h1>
            <p class="text-muted small mb-0">{{ __('updates.subtitle') }}</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('releases.index') }}" class="btn btn-outline-secondary">{{ __('releases.title') }}</a>
            @can('updates.request')
                <a href="{{ route('updates.approvals.create') }}" class="btn btn-primary">{{ __('updates.request_approval') }}</a>
            @endcan
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-3">
            <div class="card shadow-sm h-100 border-start border-warning border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('updates.status_pending') }}</div>
                    <div class="fs-3 fw-bold text-warning">{{ $counts['pending'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm h-100 border-start border-success border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('updates.status_approved') }}</div>
                    <div class="fs-3 fw-bold text-success">{{ $counts['approved'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm h-100 border-start border-info border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('updates.report_succeeded') }} ({{ __('common.all') }} — {{ __('updates.fields.reported_at') }})</div>
                    <div class="fs-3 fw-bold">{{ $counts['executed_today'] }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm h-100 border-start border-danger border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('updates.report_failed') }}</div>
                    <div class="fs-3 fw-bold text-danger">{{ $counts['failed_total'] }}</div>
                </div>
            </div>
        </div>
    </div>

    {{-- لوحة التوزيع — مواصفات البناء §9.2 --}}
    <h2 class="h5">{{ __('updates.distribution') }}</h2>
    <div class="card shadow-sm mb-3">
        <div class="card-body">
            @forelse ($distribution as $row)
                <div class="border-bottom pb-2 mb-2">
                    <div class="fw-semibold">{{ $row['installation']->name }}
                        <span class="text-muted small">({{ $row['installation']->uid }})</span>
                        <span class="text-muted small">— {{ $row['installation']->customer?->name }}</span>
                    </div>
                    <div class="row g-2 mt-1">
                        @foreach ($row['updates'] as $update)
                            <div class="col-md-6">
                                <div class="border rounded p-2 bg-light-subtle">
                                    <div>
                                        <span class="fw-semibold">{{ $update['component_name'] }}</span>
                                        <span class="font-monospace small">{{ $update['current_version'] ?? '—' }} → {{ $update['target_version'] }}</span>
                                        @if ($update['is_mandatory'])
                                            <span class="badge bg-danger">{{ __('updates.is_mandatory') }}</span>
                                        @endif
                                    </div>
                                    <div class="small text-muted">
                                        {{ __('releases.fields.channel') }}: {{ __('releases.channel_'.$update['channel']) }}
                                        @if ($update['checksum_sha256'])
                                            — SHA-256: <span class="font-monospace">{{ substr((string) $update['checksum_sha256'], 0, 16) }}…</span>
                                        @endif
                                    </div>
                                    <div>
                                        <span class="badge @if($update['approval_status'] === 'approved') bg-success @elseif($update['approval_status'] === 'pending') bg-warning text-dark @elseif(in_array($update['approval_status'], ['rejected', 'expired', 'cancelled'])) bg-secondary @else bg-light text-dark border @endif">
                                            {{ $update['approval_status'] === 'none' ? __('updates.approval_none') : __('updates.status_'.$update['approval_status']) }}
                                        </span>
                                        @if ($update['approval_id'])
                                            <a href="{{ route('updates.approvals.show', $update['approval_id']) }}" class="small text-decoration-none">{{ __('updates.fields.approval') }}</a>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="text-muted py-3">{{ __('updates.no_distribution') }}</div>
            @endforelse
        </div>
    </div>

    {{-- الموافقات --}}
    <h2 class="h5">{{ __('updates.approvals') }}</h2>
    <form method="GET" action="{{ route('updates.index') }}" class="row g-2 mb-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small text-muted">{{ __('updates.fields.status') }}</label>
            <select name="approval_status" class="form-select">
                <option value="">{{ __('common.all') }}</option>
                @foreach ($approvalStatuses as $status)
                    <option value="{{ $status }}" @selected($statusFilter === $status)>{{ __('updates.status_'.$status) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small text-muted">UID التثبيت</label>
            <input type="text" name="installation" value="{{ $installationFilter }}" class="form-control" placeholder="01HXX...">
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-outline-secondary w-100">{{ __('common.filter') }}</button>
        </div>
    </form>
    <div class="card shadow-sm mb-3">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>{{ __('updates.select_installation') }}</th>
                        <th>{{ __('updates.fields.release') }}</th>
                        <th>{{ __('updates.fields.status') }}</th>
                        <th>{{ __('updates.fields.requested_by') }}</th>
                        <th>{{ __('updates.fields.deadline') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($approvals as $approval)
                        <tr>
                            <td>
                                <a href="{{ route('updates.approvals.show', $approval) }}" class="text-decoration-none fw-semibold">{{ $approval->installation?->name }}</a>
                                <div class="small text-muted">{{ $approval->installation?->uid }}</div>
                            </td>
                            <td>
                                <span class="font-monospace">{{ $approval->release?->version }}</span>
                                <div class="small text-muted">{{ $approval->release?->component?->name }} — {{ __('releases.channel_'.$approval->release?->channel) }}</div>
                            </td>
                            <td>
                                <span class="badge @if($approval->status === 'approved') bg-success @elseif($approval->status === 'pending') bg-warning text-dark @elseif($approval->status === 'rejected') bg-danger @else bg-secondary @endif">{{ __('updates.status_'.$approval->status) }}</span>
                            </td>
                            <td>{{ $approval->requester?->name }}</td>
                            <td class="small text-muted">{{ \App\Support\Display::datetime($approval->approval_deadline_at) ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">—</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white">{{ $approvals->links() }}</div>
    </div>

    {{-- تقارير التنفيذ — بنود قبول M9: تظهر النتيجة والإصدار السابق والمستهدف --}}
    <h2 class="h5">{{ __('updates.reports') }}</h2>
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>{{ __('updates.fields.reported_at') }}</th>
                        <th>{{ __('updates.select_installation') }}</th>
                        <th>{{ __('updates.fields.component') }}</th>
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
                            <td>
                                {{ $report->installation?->name }}
                                <div class="small text-muted">{{ $report->installation?->uid }}</div>
                            </td>
                            <td>{{ $report->component?->name }}</td>
                            <td class="font-monospace">{{ $report->fromRelease?->version ?? '—' }}</td>
                            <td class="font-monospace">{{ $report->toRelease?->version ?? '—' }}</td>
                            <td>
                                <span class="badge @if($report->status === 'succeeded') bg-success @elseif($report->status === 'failed') bg-danger @else bg-info @endif">{{ __('updates.report_'.$report->status) }}</span>
                            </td>
                            <td class="small text-break">{{ $report->error_summary ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">—</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white">{{ $reports->links() }}</div>
    </div>
@endsection
