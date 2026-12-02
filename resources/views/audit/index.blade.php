@extends('layouts.admin')

@section('title', __('audit.title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h1 class="h4 mb-0">{{ __('audit.title') }}</h1>
        @can('audit.export')
            <a href="{{ route('audit.export', request()->query()) }}" class="btn btn-outline-secondary">{{ __('audit.export_csv') }}</a>
        @endcan
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('audit.index') }}" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small">{{ __('audit.filters.action') }}</label>
                    <input type="text" name="action" value="{{ $filters['action'] }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small">{{ __('audit.filters.actor_type') }}</label>
                    <select name="actor_type" class="form-select form-select-sm">
                        <option value="">{{ __('iam.users.all') }}</option>
                        @foreach (['user', 'system', 'connector', 'support_agent'] as $type)
                            <option value="{{ $type }}" @selected($filters['actor_type'] === $type)>{{ __('audit.actor_types.'.$type) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small">{{ __('audit.filters.entity_type') }}</label>
                    <input type="text" name="entity_type" value="{{ $filters['entity_type'] }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small">{{ __('audit.filters.from') }}</label>
                    <input type="date" name="from" value="{{ $filters['from'] }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label small">{{ __('audit.filters.to') }}</label>
                    <input type="date" name="to" value="{{ $filters['to'] }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-sm btn-primary">{{ __('audit.filters.apply') }}</button>
                    <a href="{{ route('audit.index') }}" class="btn btn-sm btn-outline-secondary">{{ __('audit.filters.reset') }}</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ __('audit.occurred_at') }}</th>
                        <th>{{ __('audit.actor') }}</th>
                        <th>{{ __('audit.action') }}</th>
                        <th>{{ __('audit.entity') }}</th>
                        <th>{{ __('audit.changes') }}</th>
                        <th>{{ __('audit.ip') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td class="text-nowrap">{{ \App\Support\Display::datetime($log->occurred_at) }}</td>
                            <td class="text-nowrap">
                                {{ __('audit.actor_types.'.$log->actor_type) }}
                                @if ($log->actor_id)
                                    <span class="text-muted small">#{{ $log->actor_id }}</span>
                                @endif
                            </td>
                            <td class="text-nowrap">{{ __('audit.actions.'.$log->action) ?? $log->action }}</td>
                            <td class="small text-wrap">{{ $log->entity_type ? class_basename($log->entity_type) : '—' }}{{ $log->entity_id ? '#'.$log->entity_id : '' }}</td>
                            <td class="small">
                                @if ($log->old_values || $log->new_values)
                                    <details>
                                        <summary class="text-primary" style="cursor: pointer;">{{ __('audit.changes') }}</summary>
                                        <div class="mt-1"><strong>القديم:</strong> <code class="small-code">{{ json_encode($log->old_values, JSON_UNESCAPED_UNICODE) ?? '—' }}</code></div>
                                        <div><strong>الجديد:</strong> <code class="small-code">{{ json_encode($log->new_values, JSON_UNESCAPED_UNICODE) ?? '—' }}</code></div>
                                        @if ($log->context)
                                            <div><strong>{{ __('audit.context') }}:</strong> <code class="small-code">{{ json_encode($log->context, JSON_UNESCAPED_UNICODE) }}</code></div>
                                        @endif
                                    </details>
                                @elseif ($log->context)
                                    <details>
                                        <summary class="text-primary" style="cursor: pointer;">{{ __('audit.context') }}</summary>
                                        <code class="small-code">{{ json_encode($log->context, JSON_UNESCAPED_UNICODE) }}</code>
                                    </details>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="small">{{ $log->ip ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">{{ __('audit.no_records') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white">{{ $logs->links() }}</div>
    </div>
@endsection
