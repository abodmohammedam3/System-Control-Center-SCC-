@extends('layouts.admin')

@section('title', __('billing.payment_title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-1">{{ __('billing.payment_title') }}</h1>
            <p class="text-muted small mb-0">{{ __('billing.payment_subtitle') }}</p>
        </div>
        @can('billing.payments.record')
            <a href="{{ route('billing.payments.create') }}" class="btn btn-primary">{{ __('billing.record_payment') }}</a>
        @endcan
    </div>

    <form method="GET" action="{{ route('billing.payments.index') }}" class="row g-2 mb-3">
        <div class="col-md-4 col-lg-3">
            <select name="status" class="form-select">
                <option value="">{{ __('common.all') }}</option>
                @foreach (\App\Modules\Billing\Models\Payment::STATUSES as $s)
                    <option value="{{ $s }}" @selected($filterStatus === $s)>{{ __('billing.payment_'.$s) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4 col-lg-3">
            <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="{{ __('billing.external_ref') }}">
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-secondary">{{ __('common.filter') }}</button>
        </div>
    </form>

    @if ($payments->isEmpty())
        <div class="card shadow-sm"><div class="card-body text-muted">{{ __('billing.payments_none') }}</div></div>
    @else
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>{{ __('billing.external_ref') }}</th>
                            <th>{{ __('billing.invoice_customer') }}</th>
                            <th>{{ __('billing.payment_status') }}</th>
                            <th>{{ __('billing.payment_amount') }}</th>
                            <th>{{ __('billing.payment_method') }}</th>
                            <th>{{ __('billing.unallocated_amount') }}</th>
                            <th>{{ __('billing.paid_at') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($payments as $payment)
                            <tr>
                                <td><code class="small-code">{{ $payment->external_ref ?? $payment->id }}</code></td>
                                <td class="small">{{ $payment->customer?->name }}</td>
                                <td><span class="badge badge-status-{{ $payment->status }}">{{ __('billing.payment_'.$payment->status) }}</span></td>
                                <td class="small fw-semibold">{{ number_format((float) $payment->amount, 2) }} {{ $payment->currency }}</td>
                                <td class="small">{{ __('billing.method_'.$payment->method) }}</td>
                                <td class="small">{{ number_format((float) $payment->unallocatedAmount(), 2) }}</td>
                                <td class="small">{{ \App\Support\Display::datetime($payment->paid_at) }}</td>
                                <td class="text-end"><a href="{{ route('billing.payments.show', $payment) }}" class="btn btn-sm btn-outline-secondary">{{ __('common.details') }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $payments->links() }}</div>
    @endif
@endsection
