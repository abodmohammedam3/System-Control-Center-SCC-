@extends('layouts.admin')

@section('title', __('billing.reports_title'))

@section('content')
    <div class="mb-3">
        <h1 class="h4 mb-1">{{ __('billing.reports_title') }}</h1>
        <p class="text-muted small mb-0">{{ __('billing.reports_subtitle') }}</p>
    </div>

    <form method="GET" action="{{ route('billing.reports.index') }}" class="row g-2 mb-3 align-items-end">
        <div class="col-md-3">
            <label class="form-label small">{{ __('billing.period_filter') }} — {{ __('billing.from') }}</label>
            <input type="date" name="from" value="{{ $filterFrom?->toDateString() }}" class="form-control">
        </div>
        <div class="col-md-3">
            <label class="form-label small">{{ __('billing.to') }}</label>
            <input type="date" name="to" value="{{ $filterTo?->toDateString() }}" class="form-control">
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-secondary">{{ __('billing.apply') }}</button>
        </div>
        <div class="col-auto text-muted small align-self-end pb-1">
            {{ __('billing.invoices_count') }}: {{ $invoicesCount }} — ملغاة: {{ $voidedCount }}
        </div>
    </form>

    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold">{{ __('billing.currency_breakdown') }}</div>
        @if ($byCurrency->isEmpty())
            <div class="card-body text-muted">لا فواتير صادرة في الفترة المحددة.</div>
        @else
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>{{ __('billing.currency') }}</th>
                            <th>{{ __('billing.invoices_count') }}</th>
                            <th>{{ __('billing.billed') }}</th>
                            <th>{{ __('billing.collected') }}</th>
                            <th>{{ __('billing.outstanding') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($byCurrency as $row)
                            <tr>
                                <td><span class="badge bg-secondary">{{ $row->currency }}</span></td>
                                <td class="small">{{ $row->invoices_count }}</td>
                                <td class="small fw-semibold">{{ number_format((float) $row->billed, 2) }}</td>
                                <td class="small text-success">{{ number_format((float) $row->collected, 2) }}</td>
                                <td class="small text-danger fw-semibold">{{ number_format((float) $row->outstanding, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('billing.overdue_invoices') }}</div>
                @if ($overdue->isEmpty())
                    <div class="card-body text-muted">{{ __('billing.overdue_none') }}</div>
                @else
                    <table class="table table-sm mb-0 align-middle">
                        <thead><tr><th>{{ __('billing.invoice_number') }}</th><th>{{ __('billing.invoice_customer') }}</th><th>{{ __('billing.invoice_due_date') }}</th><th>{{ __('billing.balance') }}</th></tr></thead>
                        <tbody>
                            @foreach ($overdue as $invoice)
                                <tr>
                                    <td><a href="{{ route('billing.invoices.show', $invoice) }}">{{ $invoice->number }}</a></td>
                                    <td class="small">{{ $invoice->customer?->name }}</td>
                                    <td class="small">{{ \App\Support\Display::datetime($invoice->due_date) }}</td>
                                    <td class="small text-danger fw-semibold">{{ number_format((float) $invoice->balance(), 2) }} {{ $invoice->currency }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('billing.recent_payments') }}</div>
                @if ($recentPayments->isEmpty())
                    <div class="card-body text-muted">{{ __('billing.payments_none') }}</div>
                @else
                    <table class="table table-sm mb-0 align-middle">
                        <thead><tr><th>{{ __('billing.invoice_customer') }}</th><th>{{ __('billing.payment_amount') }}</th><th>{{ __('billing.payment_status') }}</th><th>{{ __('billing.paid_at') }}</th></tr></thead>
                        <tbody>
                            @foreach ($recentPayments as $payment)
                                <tr>
                                    <td class="small">{{ $payment->customer?->name }}</td>
                                    <td class="small">{{ number_format((float) $payment->amount, 2) }} {{ $payment->currency }}</td>
                                    <td><span class="badge badge-status-{{ $payment->status }}">{{ __('billing.payment_'.$payment->status) }}</span></td>
                                    <td class="small">{{ \App\Support\Display::datetime($payment->paid_at) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    </div>
@endsection
