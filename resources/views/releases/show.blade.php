@extends('layouts.admin')

@section('title', __('releases.title').' — '.$release->version)

@section('content')
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-0">{{ $release->version }}
                <span class="badge ms-2 @if($release->status === 'released') bg-success @elseif($release->status === 'withdrawn') bg-danger @else bg-secondary @endif">{{ __('releases.status_'.$release->status) }}</span>
                @if ($release->isEffectivelyMandatory())
                    <span class="badge bg-danger">{{ __('releases.fields.is_mandatory') }}</span>
                @endif
            </h1>
            <p class="text-muted small mb-0">{{ $release->product?->name }} / {{ $release->component?->name }} — {{ __('releases.channel_'.$release->channel) }}</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('releases.index') }}" class="btn btn-outline-secondary">{{ __('releases.title') }}</a>
            @can('releases.update')
                @if ($release->status === 'draft')
                    <a href="{{ route('releases.edit', $release) }}" class="btn btn-outline-primary">{{ __('releases.edit') }}</a>
                    <form method="POST" action="{{ route('releases.publish', $release) }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-success">{{ __('releases.publish') }}</button>
                    </form>
                @elseif ($release->status === 'released')
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#withdrawModal">{{ __('releases.withdraw') }}</button>
                @endif
            @endcan
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-8">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-3">{{ __('releases.fields.version') }}</dt>
                        <dd class="col-sm-9 font-monospace">{{ $release->version }}</dd>
                        <dt class="col-sm-3">{{ __('releases.fields.product') }}</dt>
                        <dd class="col-sm-9">{{ $release->product?->name }}</dd>
                        <dt class="col-sm-3">{{ __('releases.fields.component') }}</dt>
                        <dd class="col-sm-9">{{ $release->component?->name }}</dd>
                        <dt class="col-sm-3">{{ __('releases.fields.mandatory_after') }}</dt>
                        <dd class="col-sm-9">{{ $release->mandatory_after ? \App\Support\Display::datetime($release->mandatory_after) : '—' }}</dd>
                        <dt class="col-sm-3">{{ __('releases.fields.download_url') }}</dt>
                        <dd class="col-sm-9 text-break">
                            @if ($release->download_url)
                                <span class="font-monospace small">{{ $release->download_url }}</span>
                            @else
                                <span class="text-muted small">— {{ __('releases.fields.download_url') }}: {{ __('updates.optional') }}</span>
                            @endif
                        </dd>
                        <dt class="col-sm-3">SHA-256</dt>
                        <dd class="col-sm-9 font-monospace small text-break">{{ $release->checksum_sha256 ?? '—' }}</dd>
                        <dt class="col-sm-3">{{ __('releases.fields.released_at') }}</dt>
                        <dd class="col-sm-9">{{ \App\Support\Display::datetime($release->released_at) ?? '—' }}</dd>
                        <dt class="col-sm-3">{{ __('releases.fields.created_by') }}</dt>
                        <dd class="col-sm-9">{{ $release->creator?->name ?? '—' }}</dd>
                        <dt class="col-sm-3">{{ __('releases.fields.notes') }}</dt>
                        <dd class="col-sm-9" style="white-space: pre-wrap;">{{ $release->notes ?? '—' }}</dd>
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm h-100 border-start border-primary border-3">
                <div class="card-body">
                    <div class="text-muted small">{{ __('updates.silent_install_notice') }}</div>
                </div>
            </div>
        </div>
    </div>

    {{-- لوحة توزيع الإصدار على التثبيتات — مواصفات البناء §9.2 --}}
    <h2 class="h5 mt-2">{{ __('releases.distribution') }}</h2>
    <div class="card shadow-sm mb-3">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>{{ __('updates.select_installation') }}</th>
                        <th>{{ __('releases.fields.component') }}</th>
                        <th>{{ __('updates.fields.current_version') }}</th>
                        <th>{{ __('updates.fields.status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($deployments as $deployment)
                        @php
                            $approval = $latestApprovals->get((string) $deployment->installation_id);
                        @endphp
                        <tr>
                            <td>
                                @if ($approval !== null)
                                    <a href="{{ route('updates.approvals.show', $approval) }}" class="text-decoration-none">
                                        {{ $deployment->installation?->name }}
                                    </a>
                                @else
                                    <a href="{{ route('installations.show', $deployment->installation) }}" class="text-decoration-none">
                                        {{ $deployment->installation?->name }}
                                    </a>
                                @endif
                                <div class="small text-muted">{{ $deployment->installation?->uid }}</div>
                                <div class="small text-muted">{{ $deployment->installation?->customer?->name }}</div>
                            </td>
                            <td>{{ $deployment->component?->name }}</td>
                            <td class="font-monospace">{{ $deployment->version ?? '—' }}</td>
                            <td>
                                @if ($approval !== null)
                                    <span class="badge @if($approval->status === 'approved') bg-success @elseif($approval->status === 'pending') bg-warning text-dark @elseif($approval->status === 'rejected') bg-danger @else bg-secondary @endif">{{ __('updates.status_'.$approval->status) }}</span>
                                @else
                                    <span class="badge bg-light text-dark border">{{ __('updates.approval_none') }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">{{ __('releases.no_deployments') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white">{{ $deployments->links() }}</div>
    </div>

    <h2 class="h5">{{ __('releases.reports') }}</h2>
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>{{ __('updates.fields.reported_at') }}</th>
                        <th>{{ __('updates.select_installation') }}</th>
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
                            <td class="font-monospace">{{ $report->fromRelease?->version ?? '—' }}</td>
                            <td class="font-monospace">{{ $report->toRelease?->version ?? '—' }}</td>
                            <td>
                                <span class="badge @if($report->status === 'succeeded') bg-success @elseif($report->status === 'failed') bg-danger @else bg-info @endif">{{ __('updates.report_'.$report->status) }}</span>
                            </td>
                            <td class="small text-break">{{ $report->error_summary ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">{{ __('releases.no_reports') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @can('releases.update')
        @if ($release->status === 'released')
            {{-- سحب الإصدار — سبب إلزامي (ADR-024) --}}
            <div class="modal fade" id="withdrawModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <form method="POST" action="{{ route('releases.withdraw', $release) }}" class="modal-content">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title">{{ __('releases.withdraw') }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-warning small">{{ __('releases.release_withdrawn') }}</div>
                            <label class="form-label" for="reason">{{ __('updates.reason') }} *</label>
                            <textarea name="reason" id="reason" rows="3" class="form-control" required></textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إغلاق</button>
                            <button type="submit" class="btn btn-danger">{{ __('releases.withdraw') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endcan
@endsection
