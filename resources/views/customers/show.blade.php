@extends('layouts.admin')

@section('title', __('customers.details').': '.$customer->name)

@section('content')
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h4 mb-1">{{ $customer->name }}</h1>
            <span class="badge badge-status-{{ $customer->status }}">{{ __('customers.'.$customer->status) }}</span>
        </div>
        <div class="d-flex gap-2">
            @can('customers.update')
                <a href="{{ route('customers.edit', $customer) }}" class="btn btn-outline-secondary">{{ __('customers.edit') }}</a>
            @endcan
            @can('customers.archive')
                @if (in_array('disabled', \App\Modules\Customers\Models\Customer::TRANSITIONS[$customer->status], true))
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#status-modal-disabled">
                        {{ __('customers.disable') }}
                    </button>
                @endif
                @if (in_array('active', \App\Modules\Customers\Models\Customer::TRANSITIONS[$customer->status], true))
                    <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#status-modal-active">
                        {{ __('customers.enable') }}
                    </button>
                @endif
                @if (in_array('archived', \App\Modules\Customers\Models\Customer::TRANSITIONS[$customer->status], true))
                    <button type="button" class="btn btn-outline-dark" data-bs-toggle="modal" data-bs-target="#status-modal-archived">
                        {{ __('customers.archive') }}
                    </button>
                @endif
            @endcan
        </div>
    </div>

    {{-- نوافذ تغيير الحالة --}}
    @can('customers.archive')
        @foreach (['disabled', 'active', 'archived'] as $targetStatus)
            @if (in_array($targetStatus, \App\Modules\Customers\Models\Customer::TRANSITIONS[$customer->status], true))
                <div class="modal fade" id="status-modal-{{ $targetStatus }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog">
                        <form class="modal-content" method="POST" action="{{ route('customers.status', $customer) }}">
                            @csrf
                            @method('PATCH')
                            <div class="modal-header">
                                <h5 class="modal-title">{{ __('customers.status_action') }} — {{ __('customers.'.$targetStatus) }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                            </div>
                            <div class="modal-body">
                                @if ($targetStatus === 'archived')
                                    <div class="alert alert-warning">{{ __('customers.archive_warning') }}</div>
                                @endif
                                <input type="hidden" name="status" value="{{ $targetStatus }}">
                                <label class="form-label">{{ __('customers.reason') }}</label>
                                <textarea name="reason" class="form-control" rows="2" required></textarea>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('customers.cancel') }}</button>
                                <button type="submit" class="btn btn-{{ $targetStatus === 'active' ? 'success' : ($targetStatus === 'disabled' ? 'danger' : 'dark') }}">{{ __('customers.save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        @endforeach
    @endcan

    <div class="row g-3">
        {{-- بيانات العميل --}}
        <div class="col-lg-5">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">{{ __('customers.details') }}</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-5">{{ __('customers.name') }}</dt>
                        <dd class="col-7">{{ $customer->name }}</dd>
                        <dt class="col-5">{{ __('customers.legal_name') }}</dt>
                        <dd class="col-7">{{ $customer->legal_name ?? '—' }}</dd>
                        <dt class="col-5">{{ __('customers.contact_name') }}</dt>
                        <dd class="col-7">{{ $customer->contact_name ?? '—' }}</dd>
                        <dt class="col-5">{{ __('customers.email') }}</dt>
                        <dd class="col-7">{{ $customer->email ?? '—' }}</dd>
                        <dt class="col-5">{{ __('customers.phone') }}</dt>
                        <dd class="col-7">{{ $customer->phone ?? '—' }}</dd>
                        <dt class="col-5">{{ __('customers.country') }}</dt>
                        <dd class="col-7">{{ $customer->country ?? '—' }}</dd>
                        <dt class="col-5">{{ __('customers.created_at') }}</dt>
                        <dd class="col-7">{{ \App\Support\Display::datetime($customer->created_at) }}</dd>
                        @if ($customer->notes)
                            <dt class="col-5">{{ __('customers.notes') }}</dt>
                            <dd class="col-7">{{ $customer->notes }}</dd>
                        @endif
                    </dl>
                </div>
            </div>
        </div>

        {{-- جهات الاتصال --}}
        <div class="col-lg-7">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">{{ __('customers.contacts_title') }}</span>
                    @can('customers.update')
                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#contact-add-modal">
                            + {{ __('customers.contact_add') }}
                        </button>
                    @endcan
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead>
                            <tr>
                                <th>{{ __('customers.contact_type') }}</th>
                                <th>{{ __('customers.contact_name') }}</th>
                                <th>{{ __('customers.contact_title') }}</th>
                                <th>{{ __('customers.email') }}</th>
                                <th>{{ __('customers.phone') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($customer->contacts as $contact)
                                <tr>
                                    <td><span class="badge text-bg-light">{{ __('customers.type_'.$contact->type) }}</span></td>
                                    <td>{{ $contact->name }}</td>
                                    <td>{{ $contact->title ?? '—' }}</td>
                                    <td>{{ $contact->email ?? '—' }}</td>
                                    <td>{{ $contact->phone ?? '—' }}</td>
                                    <td class="text-end">
                                        @can('customers.update')
                                            <div class="d-inline-flex gap-1">
                                                <a href="{{ route('customers.contacts.edit', [$customer, $contact]) }}" class="btn btn-sm btn-outline-secondary">{{ __('customers.edit') }}</a>
                                                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#contact-del-modal-{{ $contact->id }}">
                                                    {{ __('customers.contact_delete') }}
                                                </button>
                                            </div>
                                        @endcan
                                    </td>
                                </tr>

                                @can('customers.update')
                                <div class="modal fade" id="contact-del-modal-{{ $contact->id }}" tabindex="-1" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <form class="modal-content" method="POST" action="{{ route('customers.contacts.destroy', [$customer, $contact]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <div class="modal-header">
                                                <h5 class="modal-title">{{ __('customers.contact_delete') }}: {{ $contact->name }}</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                                            </div>
                                            <div class="modal-body">
                                                <label class="form-label">{{ __('customers.reason') }}</label>
                                                <textarea name="reason" class="form-control" rows="2" required></textarea>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('customers.cancel') }}</button>
                                                <button type="submit" class="btn btn-danger">{{ __('customers.contact_delete') }}</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                                @endcan
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">{{ __('customers.contact_none') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- نموذج إضافة جهة اتصال --}}
    @can('customers.update')
    <div class="modal fade" id="contact-add-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" method="POST" action="{{ route('customers.contacts.store', $customer) }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">{{ __('customers.contact_add') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-6">
                            <label class="form-label">{{ __('customers.contact_type') }} *</label>
                            <select name="type" class="form-select" required>
                                @foreach (\App\Modules\Customers\Models\CustomerContact::TYPES as $type)
                                    <option value="{{ $type }}">{{ __('customers.type_'.$type) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label">{{ __('customers.contact_name') }} *</label>
                            <input type="text" name="name" class="form-control" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">{{ __('customers.contact_title') }}</label>
                            <input type="text" name="title" class="form-control">
                        </div>
                        <div class="col-6">
                            <label class="form-label">{{ __('customers.email') }}</label>
                            <input type="email" name="email" class="form-control">
                        </div>
                        <div class="col-6">
                            <label class="form-label">{{ __('customers.phone') }}</label>
                            <input type="text" name="phone" class="form-control">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('customers.cancel') }}</button>
                    <button type="submit" class="btn btn-primary">{{ __('customers.save') }}</button>
                </div>
            </form>
        </div>
    </div>
    @endcan

    {{-- الملخص المالي (M5) — للمرخّصين فقط، والبيانات نفسها لا تُرسل إلا بعد فحص الصلاحية في المتحكم --}}
    @if ($billingSummary !== null)
        <div class="card shadow-sm mt-3">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold">{{ __('billing.invoice_title') }} — {{ __('billing.payment_title') }}</span>
                @can('billing.invoices.create')
                    <a href="{{ route('billing.invoices.create', ['customer_id' => $customer->id]) }}" class="btn btn-sm btn-outline-primary">{{ __('billing.create_invoice') }}</a>
                @endcan
            </div>
            <div class="card-body">
                @forelse ($billingSummary['aggregates'] as $aggregate)
                    <div class="d-flex gap-3 flex-wrap mb-2 small">
                        <span class="badge bg-secondary">{{ $aggregate->currency }}</span>
                        <span>{{ __('billing.billed') }}: <strong>{{ number_format((float) $aggregate->billed, 2) }}</strong></span>
                        <span>{{ __('billing.collected') }}: <strong class="text-success">{{ number_format((float) $aggregate->collected, 2) }}</strong></span>
                        <span>{{ __('billing.outstanding') }}: <strong class="text-danger">{{ number_format((float) $aggregate->outstanding, 2) }}</strong></span>
                    </div>
                @empty
                    <div class="text-muted small mb-2">لا فواتير صادرة بعد.</div>
                @endforelse

                @if ($billingSummary['invoices']->isNotEmpty())
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>{{ __('billing.invoice_number') }}</th><th>{{ __('billing.invoice_status') }}</th><th>{{ __('billing.invoice_total') }}</th><th>{{ __('billing.paid_amount') }}</th></tr></thead>
                        <tbody>
                            @foreach ($billingSummary['invoices'] as $invoice)
                                <tr>
                                    <td><a href="{{ route('billing.invoices.show', $invoice) }}">{{ $invoice->number }}</a></td>
                                    <td><span class="badge badge-status-{{ $invoice->status }}">{{ __('billing.invoice_'.$invoice->status) }}</span></td>
                                    <td class="small">{{ number_format((float) $invoice->total, 2) }} {{ $invoice->currency }}</td>
                                    <td class="small">{{ number_format((float) $invoice->paid_amount, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    @endif

    {{-- أقسام لاحقة (M7+) --}}
    <div class="alert alert-light border mt-3 text-muted small mb-0">
        {{ __('customers.future_sections') }}
    </div>
@endsection
