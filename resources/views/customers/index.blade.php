@extends('layouts.admin')

@section('title', __('customers.title'))

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h1 class="h4 mb-0">{{ __('customers.title') }}</h1>
        @can('customers.create')
            <a href="{{ route('customers.create') }}" class="btn btn-primary">{{ __('customers.add') }}</a>
        @endcan
    </div>

    <form method="GET" action="{{ route('customers.index') }}" class="row g-2 mb-3">
        <div class="col-md-6 col-lg-4">
            <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="{{ __('customers.search') }}">
        </div>
        <div class="col-md-3 col-lg-2">
            <select name="status" class="form-select">
                <option value="">{{ __('customers.all') }}</option>
                @foreach (\App\Modules\Customers\Models\Customer::STATUSES as $s)
                    <option value="{{ $s }}" @selected($statusFilter === $s)>{{ __('customers.'.$s) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto">
            <button type="submit" class="btn btn-outline-secondary">بحث</button>
        </div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>{{ __('customers.name') }}</th>
                        <th>{{ __('customers.legal_name') }}</th>
                        <th>{{ __('customers.email') }}</th>
                        <th>{{ __('customers.phone') }}</th>
                        <th>{{ __('customers.status') }}</th>
                        <th>{{ __('customers.contacts_count') }}</th>
                        <th>{{ __('customers.created_at') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($customers as $customer)
                        <tr>
                            <td><a href="{{ route('customers.show', $customer) }}" class="fw-semibold text-decoration-none">{{ $customer->name }}</a></td>
                            <td>{{ $customer->legal_name ?? '—' }}</td>
                            <td>{{ $customer->email ?? '—' }}</td>
                            <td>{{ $customer->phone ?? '—' }}</td>
                            <td><span class="badge badge-status-{{ $customer->status }}">{{ __('customers.'.$customer->status) }}</span></td>
                            <td>{{ $customer->contacts_count }}</td>
                            <td>{{ \App\Support\Display::datetime($customer->created_at) }}</td>
                            <td class="text-end">
                                @can('customers.update')
                                    <a href="{{ route('customers.edit', $customer) }}" class="btn btn-sm btn-outline-secondary">{{ __('customers.edit') }}</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">{{ __('customers.no_records') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white">{{ $customers->links() }}</div>
    </div>
@endsection
