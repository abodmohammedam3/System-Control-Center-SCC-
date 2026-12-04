@extends('layouts.admin')

@section('title', __('billing.invoice_title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-1">{{ __('billing.invoice_title') }}</h1>
            <p class="text-muted small mb-0">{{ __('billing.invoice_subtitle') }}</p>
        </div>
        @can('billing.invoices.create')
            <a href="{{ route('billing.invoices.create') }}" class="btn btn-primary">{{ __('billing.create_invoice') }}</a>
        @endcan
    </div>

    <form method="GET" action="{{ route('billing.invoices.index') }}" class="row g-2 mb-3">
        <div class="col-md-3 col-lg-2">
            <select name="status" class="form-select">
                <option value="">{{ __('common.all') }}</option>
                @foreach (\App\Modules\Billing\Models\Invoice::STATUSES as $s)
                    <option value="{{ $s }}" @selected($filterStatus === $s)>{{ __('billing.invoice_'.$s) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4 col-lg-3">
            <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="{{ __('billing.invoice_number') }}">
        </div>
        <div class="col-auto form-check ms-2 align-self-center">
            <input class="form-check-input" type="checkbox" name="overdue" value="1" id="overdueCheck" @checked($overdueOnly)>
            <label class="form-check-label small" for="overdueCheck">{{ __('billing.overdue') }}</label>
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-secondary">{{ __('common.filter') }}</button>
        </div>
    </form>

    @if ($invoices->isEmpty())
        <div class="card shadow-sm"><div class="card-body text-muted">{{ __('billing.invoices_none') }}</div></div>
    @else
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>{{ __('billing.invoice_number') }}</th>
                            <th>{{ __('billing.invoice_customer') }}</th>
                            <th>{{ __('billing.invoice_status') }}</th>
                            <th>{{ __('billing.invoice_total') }}</th>
                            <th>{{ __('billing.paid_amount') }}</th>
                            <th>{{ __('billing.balance') }}</th>
                            <th>{{ __('billing.invoice_due_date') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($invoices as $invoice)
                            <tr>
                                <td>
                                    <a href="{{ route('billing.invoices.show', $invoice) }}" class="text-decoration-none fw-semibold">{{ $invoice->number }}</a>
                                    @if ($invoice->isOverdue())
                                        <span class="badge bg-danger ms-1">{{ __('billing.overdue') }}</span>
                                    @endif
                                </td>
                                <td class="small">{{ $invoice->customer?->name }}</td>
                                <td><span class="badge badge-status-{{ $invoice->status }}">{{ __('billing.invoice_'.$invoice->status) }}</span></td>
                                <td class="small">{{ number_format((float) $invoice->total, 2) }} {{ $invoice->currency }}</td>
                                <td class="small">{{ number_format((float) $invoice->paid_amount, 2) }}</td>
                                <td class="small fw-semibold">{{ number_format((float) $invoice->balance(), 2) }}</td>
                                <td class="small">{{ $invoice->due_date ? \App\Support\Display::datetime($invoice->due_date) : '—' }}</td>
                                <td class="text-end"><a href="{{ route('billing.invoices.show', $invoice) }}" class="btn btn-sm btn-outline-secondary">{{ __('common.details') }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $invoices->links() }}</div>
    @endif
@endsection
