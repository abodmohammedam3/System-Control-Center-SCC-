<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Modules\Customers\Actions\AddCustomerContactAction;
use App\Modules\Customers\Actions\DeleteCustomerContactAction;
use App\Modules\Customers\Actions\UpdateCustomerContactAction;
use App\Modules\Customers\Http\Requests\CustomerContactRequest;
use App\Modules\Customers\Http\Requests\DeleteCustomerContactRequest;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerContact;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class CustomerContactController
{
    public function store(CustomerContactRequest $request, Customer $customer, AddCustomerContactAction $action): RedirectResponse
    {
        $action($request->user(), $customer, $request->only(['type', 'name', 'title', 'email', 'phone', 'notes']));

        return redirect()->route('customers.show', $customer)->with('status', __('customers.contact_added'));
    }

    public function edit(Customer $customer, CustomerContact $contact): View
    {
        // حماية IDOR: جهة الاتصال يجب أن تتبع العميل الموجود في المسار
        abort_unless((string) $contact->customer_id === (string) $customer->id, 404);

        return view('customers.contacts.edit', [
            'customer' => $customer,
            'contact' => $contact,
        ]);
    }

    public function update(CustomerContactRequest $request, Customer $customer, CustomerContact $contact, UpdateCustomerContactAction $action): RedirectResponse
    {
        abort_unless((string) $contact->customer_id === (string) $customer->id, 404);

        $action($request->user(), $contact, $request->only(['type', 'name', 'title', 'email', 'phone', 'notes']));

        return redirect()->route('customers.show', $customer)->with('status', __('customers.contact_updated'));
    }

    public function destroy(DeleteCustomerContactRequest $request, Customer $customer, CustomerContact $contact, DeleteCustomerContactAction $action): RedirectResponse
    {
        abort_unless((string) $contact->customer_id === (string) $customer->id, 404);

        $action($request->user(), $contact, (string) $request->input('reason'));

        return redirect()->route('customers.show', $customer)->with('status', __('customers.contact_deleted'));
    }
}
