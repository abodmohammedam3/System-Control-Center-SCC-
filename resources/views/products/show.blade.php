@extends('layouts.admin')

@section('title', __('products.details').': '.$product->name)

@section('content')
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-1">{{ $product->name }} <code class="small-code">{{ $product->code }}</code></h1>
            <span class="badge badge-status-{{ $product->status }}">{{ __('products.'.$product->status) }}</span>
        </div>
        <div class="d-flex gap-2">
            @can('products.update')
                <a href="{{ route('products.edit', $product) }}" class="btn btn-outline-secondary">{{ __('products.edit') }}</a>
            @endcan
            @can('products.archive')
                @if (in_array('active', \App\Modules\Products\Models\Product::TRANSITIONS[$product->status], true))
                    <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#status-modal-active">
                        {{ __('products.activate') }}
                    </button>
                @endif
                @if (in_array('retired', \App\Modules\Products\Models\Product::TRANSITIONS[$product->status], true))
                    <button type="button" class="btn btn-outline-dark" data-bs-toggle="modal" data-bs-target="#status-modal-retired">
                        {{ __('products.retire') }}
                    </button>
                @endif
            @endcan
        </div>
    </div>

    {{-- نوافذ تغيير الحالة --}}
    @can('products.archive')
        @foreach (['active', 'retired'] as $targetStatus)
            @if (in_array($targetStatus, \App\Modules\Products\Models\Product::TRANSITIONS[$product->status], true))
                <div class="modal fade" id="status-modal-{{ $targetStatus }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog">
                        <form class="modal-content" method="POST" action="{{ route('products.status', $product) }}">
                            @csrf
                            @method('PATCH')
                            <div class="modal-header">
                                <h5 class="modal-title">{{ __('products.status_action') }} — {{ __('products.'.$targetStatus) }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                            </div>
                            <div class="modal-body">
                                @if ($targetStatus === 'retired')
                                    <div class="alert alert-warning">{{ __('products.retire_warning') }}</div>
                                @endif
                                <input type="hidden" name="status" value="{{ $targetStatus }}">
                                <label class="form-label">{{ __('products.reason') }}</label>
                                <textarea name="reason" class="form-control" rows="2" required></textarea>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('products.cancel') }}</button>
                                <button type="submit" class="btn btn-{{ $targetStatus === 'active' ? 'success' : 'dark' }}">{{ __('products.save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        @endforeach
    @endcan

    {{-- بيانات المنتج --}}
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold">{{ __('products.details') }}</div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-md-2">{{ __('products.code') }}</dt>
                <dd class="col-md-4"><code class="small-code">{{ $product->code }}</code></dd>
                <dt class="col-md-2">{{ __('products.current_version') }}</dt>
                <dd class="col-md-4">{{ $product->current_version ?? '—' }}</dd>
                <dt class="col-md-2">{{ __('products.description') }}</dt>
                <dd class="col-md-10">{{ $product->description ?? '—' }}</dd>
            </dl>
        </div>
    </div>

    {{-- المكونات --}}
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold">{{ __('products.components') }}</span>
            @can('components.create')
                <a href="{{ route('products.components.create', $product) }}" class="btn btn-sm btn-outline-primary">+ {{ __('products.component_add') }}</a>
            @endcan
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ __('products.component_name') }}</th>
                        <th>{{ __('products.component_type') }}</th>
                        <th>{{ __('products.component_version') }}</th>
                        <th>{{ __('products.component_is_required') }}</th>
                        <th>{{ __('products.status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($product->components as $component)
                        <tr>
                            <td>{{ $component->name }}</td>
                            <td><span class="badge text-bg-light">{{ __('products.type_'.$component->type) }}</span></td>
                            <td>{{ $component->current_version ?? '—' }}</td>
                            <td>
                                @if ($component->is_required)
                                    <span class="badge badge-status-active">{{ __('products.component_required') }}</span>
                                @else
                                    <span class="badge text-bg-light">{{ __('products.component_optional') }}</span>
                                @endif
                            </td>
                            <td><span class="badge badge-status-{{ $component->status }}">{{ __('products.'.$component->status) }}</span></td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    @can('components.update')
                                        <a href="{{ route('products.components.edit', [$product, $component]) }}" class="btn btn-sm btn-outline-secondary">{{ __('products.edit') }}</a>
                                    @endcan
                                    @can('components.archive')
                                        @if (in_array('active', \App\Modules\Products\Models\ProductComponent::TRANSITIONS[$component->status], true))
                                            <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#comp-status-modal-active-{{ $component->id }}">
                                                {{ __('products.activate') }}
                                            </button>
                                        @endif
                                        @if (in_array('retired', \App\Modules\Products\Models\ProductComponent::TRANSITIONS[$component->status], true))
                                            <button type="button" class="btn btn-sm btn-outline-dark" data-bs-toggle="modal" data-bs-target="#comp-status-modal-retired-{{ $component->id }}">
                                                {{ __('products.retire') }}
                                            </button>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>

                        @can('components.archive')
                            @foreach (['active', 'retired'] as $compTarget)
                                @if (in_array($compTarget, \App\Modules\Products\Models\ProductComponent::TRANSITIONS[$component->status], true))
                                    <div class="modal fade" id="comp-status-modal-{{ $compTarget }}-{{ $component->id }}" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog">
                                            <form class="modal-content" method="POST" action="{{ route('products.components.status', [$product, $component]) }}">
                                                @csrf
                                                @method('PATCH')
                                                <div class="modal-header">
                                                    <h5 class="modal-title">{{ $component->name }} — {{ __('products.'.$compTarget) }}</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <input type="hidden" name="status" value="{{ $compTarget }}">
                                                    <label class="form-label">{{ __('products.reason') }}</label>
                                                    <textarea name="reason" class="form-control" rows="2" required></textarea>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('products.cancel') }}</button>
                                                    <button type="submit" class="btn btn-{{ $compTarget === 'active' ? 'success' : 'dark' }}">{{ __('products.save') }}</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                @endif
                            @endforeach
                        @endcan
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">{{ __('products.component_none') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- الميزات --}}
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold">{{ __('products.features') }}</span>
            @can('features.create')
                <a href="{{ route('products.features.create', $product) }}" class="btn btn-sm btn-outline-primary">+ {{ __('products.feature_add') }}</a>
            @endcan
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ __('products.feature_key') }}</th>
                        <th>{{ __('products.feature_name') }}</th>
                        <th>{{ __('products.feature_default') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($product->features as $feature)
                        <tr>
                            <td><code class="small-code">{{ $feature->key }}</code></td>
                            <td>
                                {{ $feature->name }}
                                @if ($feature->description)
                                    <div class="text-muted small">{{ $feature->description }}</div>
                                @endif
                            </td>
                            <td>
                                @if ($feature->default_enabled)
                                    <span class="badge badge-status-active">{{ __('products.feature_default_on') }}</span>
                                @else
                                    <span class="badge text-bg-light">{{ __('products.feature_default_off') }}</span>
                                @endif
                            </td>
                            <td class="text-end">
                                @can('features.update')
                                    <a href="{{ route('products.features.edit', [$product, $feature]) }}" class="btn btn-sm btn-outline-secondary">{{ __('products.edit') }}</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">{{ __('products.feature_none') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
