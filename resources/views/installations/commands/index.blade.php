@extends('layouts.admin')

@section('title', __('connector.commands_title').': '.$installation->name)

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-0">{{ __('connector.commands_title') }}</h1>
            <p class="text-muted small mb-0">{{ __('connector.commands_subtitle') }}</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('installations.show', $installation) }}" class="btn btn-outline-secondary">{{ __('installations.details') }}</a>
            <a href="{{ route('monitoring.show', $installation) }}" class="btn btn-outline-secondary">{{ __('connector.monitoring_title') }}</a>
        </div>
    </div>

    <div class="alert alert-info small py-2">{{ __('connector.payload_type_note') }}</div>

    @can('commands.create')
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-transparent">{{ __('connector.command_queue') }}</div>
            <div class="card-body">
                <form method="POST" action="{{ route('installations.commands.store', $installation) }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-3">
                        <label class="form-label" for="command-type">{{ __('connector.command_type') }}</label>
                        <select name="type" id="command-type" class="form-select" required>
                            @foreach (\App\Connector\Models\ConnectorCommand::TYPES as $type)
                                <option value="{{ $type }}">{{ $type }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="command-payload">{{ __('connector.command_payload') }}</label>
                        <input type="text" name="payload" id="command-payload" class="form-control font-monospace" placeholder='{"key": "value"}'>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="command-idempotency">{{ __('connector.command_idempotency_key') }}</label>
                        <input type="text" name="idempotency_key" id="command-idempotency" class="form-control" maxlength="128">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100">{{ __('connector.command_queue') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endcan

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>{{ __('connector.command_type') }}</th>
                        <th>{{ __('connector.command_status') }}</th>
                        <th>{{ __('connector.command_payload') }}</th>
                        <th>{{ __('connector.command_created_at') }}</th>
                        <th>{{ __('connector.command_delivered_at') }}</th>
                        <th>{{ __('connector.command_result_at') }}</th>
                        <th>{{ __('connector.command_expires_at') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($commands as $command)
                        <tr>
                            <td><code class="small-code">{{ $command->getKey() }}</code></td>
                            <td><span class="badge text-bg-light font-monospace">{{ $command->type }}</span></td>
                            <td><span class="badge badge-command-{{ $command->status }}">{{ __('connector.command_'.$command->status) }}</span></td>
                            <td class="small font-monospace" style="max-width: 220px; overflow-wrap: anywhere;">{{ $command->payload ? json_encode($command->payload, JSON_UNESCAPED_UNICODE) : '—' }}</td>
                            <td>{{ \App\Support\Display::datetime($command->created_at) }}</td>
                            <td>{{ \App\Support\Display::datetime($command->delivered_at) ?? '—' }}</td>
                            <td>
                                @if ($command->result_at)
                                    {{ \App\Support\Display::datetime($command->result_at) }}
                                    <div class="small text-muted" style="max-width: 180px; overflow-wrap: anywhere;">{{ $command->result ? json_encode($command->result, JSON_UNESCAPED_UNICODE) : '' }}</div>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ \App\Support\Display::datetime($command->expires_at) ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">{{ __('installations.none') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
