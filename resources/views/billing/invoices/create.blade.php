@extends('layouts.admin')

@section('title', __('billing.create_invoice'))

@section('content')
    <h1 class="h4 mb-1">{{ __('billing.create_invoice') }}</h1>
    <p class="text-muted small mb-3">{{ __('billing.invoice_subtitle') }}</p>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="POST" action="{{ route('billing.invoices.store') }}" id="invoiceForm">
                @csrf
                <div class="row g-3 mb-2">
                    <div class="col-md-6">
                        <label class="form-label">{{ __('billing.invoice_customer') }} *</label>
                        <select name="customer_id" id="customerSelect" class="form-select @error('customer_id') is-invalid @enderror" required>
                            <option value="">— اختر العميل —</option>
                            @foreach ($customers as $c)
                                <option value="{{ $c->id }}" @selected(old('customer_id', $customer?->id) === $c->id)>{{ $c->name }}</option>
                            @endforeach
                        </select>
                        @error('customer_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">تغيير العميل يعيد تحميل الصفحة لجلب اشتراكاته.</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ __('billing.currency') }}</label>
                        <input type="text" name="currency" value="{{ old('currency') }}" class="form-control @error('currency') is-invalid @enderror" maxlength="3" placeholder="افتراضي النظام">
                        @error('currency')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ __('billing.invoice_due_date') }}</label>
                        <input type="date" name="due_date" value="{{ old('due_date') }}" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">{{ __('billing.linked_subscription') }}</label>
                        <select name="subscription_id" class="form-select">
                            <option value="">{{ __('billing.none') }}</option>
                            @foreach ($subscriptions as $subscription)
                                <option value="{{ $subscription->id }}" @selected(old('subscription_id') === $subscription->id)>{{ $subscription->id }} — {{ \App\Support\Display::datetime($subscription->period_start) }} → {{ \App\Support\Display::datetime($subscription->period_end) }}</option>
                            @endforeach
                        </select>
                        @error('subscription_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">{{ __('licensing.notes') }}</label>
                        <input type="text" name="notes" value="{{ old('notes') }}" class="form-control">
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table align-middle" id="itemsTable">
                        <thead>
                            <tr>
                                <th style="min-width:220px">{{ __('billing.item_description') }} *</th>
                                <th style="width:110px">{{ __('billing.quantity') }} *</th>
                                <th style="width:130px">{{ __('billing.item_unit_price') }} *</th>
                                <th style="width:120px">{{ __('billing.item_discount') }}</th>
                                <th style="width:110px">{{ __('billing.item_tax_rate') }}</th>
                                <th>{{ __('billing.line_total') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $oldItems = old('items', []);
                            @endphp
                            @forelse ($oldItems as $i => $item)
                                <tr class="item-row">
                                    <td><input type="text" name="items[{{ $i }}][description]" value="{{ $item['description'] ?? '' }}" class="form-control form-control-sm" required></td>
                                    <td><input type="number" step="0.01" min="0.01" name="items[{{ $i }}][quantity]" value="{{ $item['quantity'] ?? '' }}" class="form-control form-control-sm qty" required></td>
                                    <td><input type="number" step="0.01" min="0" name="items[{{ $i }}][unit_price]" value="{{ $item['unit_price'] ?? '' }}" class="form-control form-control-sm price" required></td>
                                    <td><input type="number" step="0.01" min="0" name="items[{{ $i }}][discount]" value="{{ $item['discount'] ?? '0' }}" class="form-control form-control-sm discount"></td>
                                    <td><input type="number" step="0.01" min="0" max="100" name="items[{{ $i }}][tax_rate]" value="{{ $item['tax_rate'] ?? '0' }}" class="form-control form-control-sm tax"></td>
                                    <td class="line-total small">—</td>
                                    <td><button type="button" class="btn btn-sm btn-outline-danger remove-item">✕</button></td>
                                </tr>
                            @empty
                                <tr class="item-row">
                                    <td><input type="text" name="items[0][description]" class="form-control form-control-sm" required></td>
                                    <td><input type="number" step="0.01" min="0.01" name="items[0][quantity]" class="form-control form-control-sm qty" required></td>
                                    <td><input type="number" step="0.01" min="0" name="items[0][unit_price]" class="form-control form-control-sm price" required></td>
                                    <td><input type="number" step="0.01" min="0" name="items[0][discount]" value="0" class="form-control form-control-sm discount"></td>
                                    <td><input type="number" step="0.01" min="0" max="100" name="items[0][tax_rate]" value="0" class="form-control form-control-sm tax"></td>
                                    <td class="line-total small">—</td>
                                    <td><button type="button" class="btn btn-sm btn-outline-danger remove-item">✕</button></td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @error('items')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                @foreach ($errors->all() as $e)
                    @if (str_starts_with($e, 'الخصم') || str_starts_with($e, 'نسبة'))
                        <div class="text-danger small mb-2">{{ $e }}</div>
                    @endif
                @endforeach

                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <button type="button" id="addItem" class="btn btn-sm btn-outline-primary">{{ __('billing.add_item') }}</button>
                    <div class="ms-auto text-end">
                        <div class="small text-muted">{{ __('billing.subtotal') }}: <strong id="sumSubtotal">0.00</strong></div>
                        <div class="small text-muted">{{ __('billing.invoice_total') }}: <strong id="sumTotal">0.00</strong> (مع الضريبة)</div>
                    </div>
                </div>

                <div class="mt-3">
                    <button type="submit" class="btn btn-primary">{{ __('common.save') }}</button>
                    <a href="{{ route('billing.invoices.index') }}" class="btn btn-outline-secondary">إلغاء</a>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const table = document.getElementById('itemsTable');
            const template = table.querySelector('tbody tr.item-row').cloneNode(true);

            function recalc() {
                let subtotal = 0, total = 0;
                table.querySelectorAll('tr.item-row').forEach(function (row) {
                    const qty = parseFloat(row.querySelector('.qty').value) || 0;
                    const price = parseFloat(row.querySelector('.price').value) || 0;
                    const disc = parseFloat(row.querySelector('.discount').value) || 0;
                    const tax = parseFloat(row.querySelector('.tax').value) || 0;
                    const gross = Math.round(qty * price * 100) / 100;
                    const net = Math.max(gross - disc, 0);
                    const taxAmount = Math.round(net * tax / 100 * 100) / 100;
                    const lineTotal = net + taxAmount;
                    subtotal += net;
                    total += lineTotal;
                    row.querySelector('.line-total').textContent = (Math.round(lineTotal * 100) / 100).toFixed(2);
                });
                document.getElementById('sumSubtotal').textContent = (Math.round(subtotal * 100) / 100).toFixed(2);
                document.getElementById('sumTotal').textContent = (Math.round(total * 100) / 100).toFixed(2);
            }

            document.getElementById('addItem').addEventListener('click', function () {
                const clone = template.cloneNode(true);
                clone.querySelectorAll('input').forEach(function (input) {
                    input.value = input.classList.contains('discount') || input.classList.contains('tax') ? '0' : '';
                });
                table.querySelector('tbody').appendChild(clone);
                recalc();
            });

            table.addEventListener('click', function (event) {
                if (event.target.classList.contains('remove-item')) {
                    const rows = table.querySelectorAll('tr.item-row');
                    if (rows.length > 1) event.target.closest('tr').remove();
                    recalc();
                }
            });

            table.addEventListener('input', recalc);
            recalc();
        });
    </script>
@endsection
