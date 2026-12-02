<?php

namespace Tests\Feature\Customers;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerContact;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M2: جهات اتصال العميل (قانونية/تجارية) — إضافة وتعديل وحذف مع تدقيق وحماية IDOR.
 */
final class CustomerContactsTest extends TestCase
{
    #[Test]
    public function contact_can_be_added_and_is_audited(): void
    {
        $admin = $this->confirmedAdmin();
        $customer = Customer::factory()->create();

        $this->asUser($admin)->post(route('customers.contacts.store', $customer), [
            'type' => 'legal',
            'name' => 'أحمد المانع',
            'title' => 'المستشار القانوني',
            'email' => 'Legal@Customer.com',
            'phone' => '+967771111111',
        ])->assertRedirect(route('customers.show', $customer));

        $contact = $customer->contacts()->first();
        $this->assertNotNull($contact);
        $this->assertSame('legal', $contact->type);
        $this->assertSame('legal@customer.com', $contact->email);

        $audit = AuditLog::query()->where('action', 'customers.contacts.created')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame((string) $contact->id, $audit->entity_id);
    }

    #[Test]
    public function invalid_contact_type_is_rejected(): void
    {
        $admin = $this->confirmedAdmin();
        $customer = Customer::factory()->create();

        $this->asUser($admin)->post(route('customers.contacts.store', $customer), [
            'type' => 'hacker',
            'name' => 'جهة وهمية',
        ])->assertSessionHasErrors('type');

        $this->assertSame(0, $customer->contacts()->count());
    }

    #[Test]
    public function contact_can_be_updated_with_audit_trail(): void
    {
        $admin = $this->confirmedAdmin();
        $contact = CustomerContact::factory()->create(['name' => 'الاسم الأصلي']);

        $this->asUser($admin)->put(route('customers.contacts.update', [$contact->customer, $contact]), [
            'type' => 'commercial',
            'name' => 'الاسم المعدل',
        ])->assertRedirect();

        $contact->refresh();
        $this->assertSame('الاسم المعدل', $contact->name);

        $audit = AuditLog::query()->where('action', 'customers.contacts.updated')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('الاسم الأصلي', $audit->old_values['name']);
    }

    #[Test]
    public function contact_can_be_deleted_with_reason_and_is_soft_deleted(): void
    {
        $admin = $this->confirmedAdmin();
        $contact = CustomerContact::factory()->create();

        $this->asUser($admin)->delete(route('customers.contacts.destroy', [$contact->customer, $contact]), [
            'reason' => 'جهة اتصال أُدخلت بالخطأ',
        ])->assertRedirect();

        $this->assertSoftDeleted($contact);

        $audit = AuditLog::query()->where('action', 'customers.contacts.deleted')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('جهة اتصال أُدخلت بالخطأ', $audit->context['reason']);
    }

    #[Test]
    public function deleting_contact_requires_a_reason(): void
    {
        $admin = $this->confirmedAdmin();
        $contact = CustomerContact::factory()->create();

        $this->asUser($admin)->delete(route('customers.contacts.destroy', [$contact->customer, $contact]), [])
            ->assertSessionHasErrors('reason');

        $this->assertDatabaseHas('customer_contacts', ['id' => $contact->id, 'deleted_at' => null]);
    }

    #[Test]
    public function contact_of_another_customer_is_not_accessible_via_customer_route(): void
    {
        $admin = $this->confirmedAdmin();
        $customerA = Customer::factory()->create();
        $customerB = Customer::factory()->create();
        $contactOfB = CustomerContact::factory()->create(['customer_id' => $customerB->id]);

        // محاولة تعديل/حذف جهة اتصال B عبر مسار العميل A — يجب أن تفشل بـ 404
        $this->asUser($admin)->put(route('customers.contacts.update', [$customerA, $contactOfB]), [
            'type' => 'legal',
            'name' => 'اختراق محاول',
        ])->assertNotFound();

        $this->asUser($admin)->delete(route('customers.contacts.destroy', [$customerA, $contactOfB]), [
            'reason' => 'محاولة حذف عبر مسار خاطئ',
        ])->assertNotFound();

        $contactOfB->refresh();
        $this->assertNull($contactOfB->deleted_at);
        $this->assertNotSame('اختراق محاول', $contactOfB->name);
    }
}
