@extends('layouts.admin')

@section('title', __('billing.invoice_title').' — '.$invoice->number)

@section('content')
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-1">{{ __('billing.invoice_title') }} — {{ $invoice->number }}</h1>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge badge-status-{{ $invoice->status }}">{{ __('billing.invoice_'.$invoice->status) }}</span>
                @if ($invoice->isOverdue())
                    <span class="badge bg-danger">{{ __('billing.overdue') }}</span>
                @endif
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('billing.invoices.update')
                @if ($invoice->status === 'draft')
                    <a href="{{ route('billing.invoices.edit', $invoice) }}" class="btn btn-outline-primary">{{ __('billing.edit_invoice') }}</a>
                @endif
            @endcan
            @can('billing.invoices.issue')
                @if ($invoice->status === 'draft')
                    <form method="POST" action="{{ route('billing.invoices.issue', $invoice) }}">
                        @csrf
                        <button type="submit" class="btn btn-success">{{ __('billing.issue_invoice') }}</button>
                    </form>
                @endif
            @endcan
            @can('billing.invoices.void')
                @if (in_array($invoice->status, ['draft', 'issued']))
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modal-invoice-void">{{ __('billing.void_invoice') }}</button>
                @endif
            @endcan
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-5">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('common.details') }}</div>
                <ul class="list-group list-group-flush">
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('billing.invoice_customer') }}</span>
                        <a href="{{ route('customers.show', $invoice->customer) }}">{{ $invoice->customer->name }}</a>
                    </li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('billing.linked_subscription') }}</span>
                        <span>
                            @if ($invoice->subscription)
                                <a href="{{ route('subscriptions.show', $invoice->subscription) }}"><code class="small-code">{{ $invoice->subscription->id }}</code></a>
                            @else
                                {{ __('billing.none') }}
                            @endif
                        </span>
                    </li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('billing.invoice_issued_at') }}</span><span>{{ $invoice->issued_at ? \App\Support\Display::datetime($invoice->issued_at) : '—' }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('billing.invoice_issued_by') }}</span><span>{{ $invoice->issuer?->name ?? '—' }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('billing.invoice_due_date') }}</span><span>{{ $invoice->due_date ? \App\Support\Display::datetime($invoice->due_date) : '—' }}</span></li>
                    @if ($invoice->void_reason)
                        <li class="list-group-item"><span class="text-muted small">سبب الإلغاء:</span> {{ $invoice->void_reason }}</li>
                    @endif
                    @if ($invoice->notes)
                        <li class="list-group-item"><span class="text-muted small">{{ __('licensing.notes') }}:</span><br>{{ $invoice->notes }}</li>
                    @endif
                </ul>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('billing.invoice_totals') ?? __('billing.invoice_items') }}</div>
                <div class="card-body p-0">
                    <table class="table mb-0 align-middle">
                        <thead>
                            <tr>
                                <th>{{ __('billing.item_description') }}</th>
                                <th>{{ __('billing.quantity') }}</th>
                                <th>{{ __('billing.item_unit_price') }}</th>
                                <th>{{ __('billing.item_discount') }}</th>
                                <th>{{ __('billing.item_tax_rate') }}</th>
                                <th>{{ __('billing.line_total') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $item)
                                <tr>
                                    <td>
                                        {{ $item->description }}
                                        @if ($item->service_plan_id)
                                            <div class="text-muted small"><a href="{{ route('billing.plans.show', $item->servicePlan) }}">{{ __('billing.linked_plan') }}: {{ $item->servicePlan->code }}</a></div>
                                        @endif
                                    </td>
                                    <td class="small">{{ $item->quantity }}</td>
                                    <td class="small">{{ number_format((float) $item->unit_price, 2) }}</td>
                                    <td class="small">{{ number_format((float) $item->discount, 2) }}</td>
                                    <td class="small">{{ $item->tax_rate }}%</td>
                                    <td class="small fw-semibold">{{ number_format((float) $item->line_total, 2) }} {{ $invoice->currency }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr><td colspan="5" class="text-muted">{{ __('billing.subtotal') }}</td><td class="small">{{ number_format((float) $invoice->subtotal, 2) }} {{ $invoice->currency }}</td></tr>
                            <tr><td colspan="5" class="text-muted">{{ __('billing.tax_total') }}</td><td class="small">{{ number_format((float) $invoice->tax_total, 2) }}</td></tr>
                            <tr><td colspan="5" class="fw-semibold">{{ __('billing.invoice_total') }}</td><td class="fw-bold">{{ number_format((float) $invoice->total, 2) }} {{ $invoice->currency }}</td></tr>
                            <tr><td colspan="5" class="text-success">{{ __('billing.paid_amount') }}</td><td class="text-success">{{ number_format((float) $invoice->paid_amount, 2) }}</td></tr>
                            <tr><td colspan="5" class="fw-semibold text-danger">{{ __('billing.balance') }}</td><td class="fw-bold text-danger">{{ number_format((float) $invoice->balance(), 2) }}</td></tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('billing.invoice_allocations') }}</div>
                @if ($allocations->isEmpty())
                    <div class="card-body text-muted">{{ __('billing.no_allocations') }}</div>
                @else
                    <table class="table table-sm mb-0 align-middle">
                        <thead><tr><th>{{ __('billing.payment_title') }}</th><th>{{ __('billing.payment_status') }}</th><th>{{ __('billing.payment_amount') }}</th><th>{{ __('licensing.period_start') }}</th></tr></thead>
                        <tbody>
                            @foreach ($allocations as $allocation)
                                <tr>
                                    <td><a href="{{ route('billing.payments.show', $allocation->payment) }}"><code class="small-code">{{ $allocation->payment_id }}</code></a></td>
                                    <td><span class="badge badge-status-{{ $allocation->payment->status }}">{{ __('billing.payment_'.$allocation->payment->status) }}</span></td>
                                    <td class="small">{{ number_format((float) $allocation->amount, 2) }} {{ $invoice->currency }}</td>
                                    <td class="small">{{ \App\Support\Display::datetime($allocation->created_at) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('billing.invoice_events') }}</div>
                @if ($events->isEmpty())
                    <div class="card-body text-muted">{{ __('billing.no_events') }}</div>
                @else
                    <ul class="list-group list-group-flush">
                        @foreach ($events as $event)
                            <li class="list-group-item d-flex justify-content-between align-items-start gap-2">
                                <span class="badge bg-secondary-subtle text-secondary mt-1">{{ $event->type }}</span>
                                <span class="small flex-grow-1 text-start">
                                    {{ \App\Support\Display::datetime($event->occurred_at) }}
                                    — {{ $event->actor?->name ?? ($event->actor_type === 'system' ? 'النظام' : '—') }}
                                    <br><code class="small-code">{{ json_encode($event->payload, JSON_UNESCAPED_UNICODE) }}</code>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>

    @can('billing.invoices.void')
        @if (in_array($invoice->status, ['draft', 'issued']))
            <div class="modal fade" id="modal-invoice-void" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('billing.invoices.void', $invoice) }}">
                            @csrf
                            <div class="modal-header"><h5 class="modal-title">{{ __('billing.void_invoice') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <div class="alert alert-warning small">الإلغاء نهائي — لا يمكن الرجوع من حالة void.</div>
                                <label class="form-label">السبب *</label>
                                <textarea name="reason" rows="3" class="form-control" required minlength="3"></textarea>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إلغاء</button>
                                <button type="submit" class="btn btn-danger">{{ __('billing.void_invoice') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    @endcan
@endsection
