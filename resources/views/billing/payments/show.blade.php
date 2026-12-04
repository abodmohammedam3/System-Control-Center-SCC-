@extends('layouts.admin')

@section('title', __('billing.payment_title'))

@section('content')
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-1">{{ __('billing.payment_title') }}</h1>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge badge-status-{{ $payment->status }}">{{ __('billing.payment_'.$payment->status) }}</span>
                <code class="small-code">{{ $payment->id }}</code>
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('billing.payments.confirm')
                @if ($payment->status === 'pending')
                    <form method="POST" action="{{ route('billing.payments.confirm', $payment) }}">
                        @csrf
                        <button type="submit" class="btn btn-success">{{ __('billing.confirm_payment') }}</button>
                    </form>
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modal-payment-fail">{{ __('billing.fail_payment') }}</button>
                @endif
            @endcan
            @can('billing.payments.reverse')
                @if ($payment->status === 'confirmed')
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modal-payment-reverse">{{ __('billing.reverse_payment') }}</button>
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
                        <a href="{{ route('customers.show', $payment->customer) }}">{{ $payment->customer->name }}</a>
                    </li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('billing.payment_amount') }}</span><strong>{{ number_format((float) $payment->amount, 2) }} {{ $payment->currency }}</strong></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('billing.unallocated_amount') }}</span><span>{{ number_format((float) $payment->unallocatedAmount(), 2) }} {{ $payment->currency }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('billing.payment_method') }}</span><span>{{ __('billing.method_'.$payment->method) }}</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('billing.external_ref') }}</span><code class="small-code">{{ $payment->external_ref ?? '—' }}</code></li>
                    <li class="list-group-item d-flex justify-content-between"><span>{{ __('billing.paid_at') }}</span><span>{{ \App\Support\Display::datetime($payment->paid_at) }}</span></li>
                    @if ($payment->fail_reason)
                        <li class="list-group-item"><span class="text-muted small">{{ __('billing.fail_reason') }}:</span> {{ $payment->fail_reason }}</li>
                    @endif
                    @if ($payment->reversal_reason)
                        <li class="list-group-item"><span class="text-muted small">{{ __('billing.reversal_reason') }}:</span> {{ $payment->reversal_reason }}</li>
                    @endif
                    @if ($payment->notes)
                        <li class="list-group-item"><span class="text-muted small">{{ __('licensing.notes') }}:</span><br>{{ $payment->notes }}</li>
                    @endif
                </ul>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('billing.allocations_table') }}</div>
                @if ($allocations->isEmpty())
                    <div class="card-body text-muted">{{ __('billing.no_allocations') }}</div>
                @else
                    <table class="table table-sm mb-0 align-middle">
                        <thead><tr><th>{{ __('billing.invoice_number') }}</th><th>{{ __('billing.invoice_customer') }}</th><th>{{ __('billing.payment_amount') }}</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($allocations as $allocation)
                                <tr>
                                    <td><a href="{{ route('billing.invoices.show', $allocation->invoice) }}">{{ $allocation->invoice->number }}</a></td>
                                    <td class="small">{{ $allocation->invoice->customer->name }}</td>
                                    <td class="small">{{ number_format((float) $allocation->amount, 2) }} {{ $payment->currency }}</td>
                                    <td class="small text-muted">{{ \App\Support\Display::datetime($allocation->created_at) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    </div>

    @can('billing.payments.allocate')
        @if ($payment->status === 'confirmed' && $openInvoices->isNotEmpty())
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">{{ __('billing.allocate_payment') }}</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('billing.payments.allocate', $payment) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-6">
                            <label class="form-label">{{ __('billing.invoice_number') }} *</label>
                            <select name="invoice_id" class="form-select" required>
                                @foreach ($openInvoices as $invoice)
                                    <option value="{{ $invoice->id }}">{{ $invoice->number }} — الرصيد {{ number_format((float) $invoice->balance(), 2) }} {{ $invoice->currency }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">{{ __('billing.payment_amount') }} *</label>
                            <input type="number" step="0.01" min="0.01" name="amount" class="form-control" required>
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-primary w-100">{{ __('billing.allocate_payment') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endcan

    <div class="card shadow-sm">
        <div class="card-header bg-white fw-semibold">{{ __('billing.payment_events') }}</div>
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

    @can('billing.payments.confirm')
        @if ($payment->status === 'pending')
            <div class="modal fade" id="modal-payment-fail" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('billing.payments.fail', $payment) }}">
                            @csrf
                            <div class="modal-header"><h5 class="modal-title">{{ __('billing.fail_payment') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <label class="form-label">{{ __('billing.fail_reason') }} *</label>
                                <textarea name="reason" rows="3" class="form-control" required minlength="3"></textarea>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إلغاء</button>
                                <button type="submit" class="btn btn-danger">{{ __('billing.fail_payment') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    @endcan

    @can('billing.payments.reverse')
        @if ($payment->status === 'confirmed')
            <div class="modal fade" id="modal-payment-reverse" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('billing.payments.reverse', $payment) }}">
                            @csrf
                            <div class="modal-header"><h5 class="modal-title">{{ __('billing.reverse_payment') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                            <div class="modal-body">
                                <div class="alert alert-warning small">العكس يحيد أثر التوزيعات عن الفواتير ويعيد أرصدتها — لا حذف لأي سجل.</div>
                                <label class="form-label">{{ __('billing.reversal_reason') }} *</label>
                                <textarea name="reason" rows="3" class="form-control" required minlength="3"></textarea>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إلغاء</button>
                                <button type="submit" class="btn btn-danger">{{ __('billing.reverse_payment') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    @endcan
@endsection
