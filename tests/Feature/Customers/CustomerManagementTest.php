<?php

namespace Tests\Feature\Customers;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\Customer;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M2: إدارة العملاء — إنشاء وتعديل وحالات بلا حذف، بحث وفلترة، مع تدقيق كامل.
 * الانتقالات المسموحة فقط عبر آلة الحالة (خطة التنفيذ §7): active→disabled/archived،
 * disabled→active/archived، وarchived نهائي.
 */
final class CustomerManagementTest extends TestCase
{
    #[Test]
    public function admin_can_create_customer_and_it_is_audited(): void
    {
        $admin = $this->confirmedAdmin();

        $this->asUser($admin)->post(route('customers.store'), [
            'name' => 'شركة الأنظمة المتقدمة',
            'legal_name' => 'شركة الأنظمة المتقدمة المحدودة',
            'email' => 'Info@AdvancedSystems.com',
            'phone' => '+967771234567',
            'country' => 'اليمن',
        ])->assertRedirect();

        $customer = Customer::query()->where('email', 'info@advancedsystems.com')->first();
        $this->assertNotNull($customer);
        $this->assertSame('active', $customer->status);
        $this->assertSame('شركة الأنظمة المتقدمة', $customer->name);

        $audit = AuditLog::query()->where('action', 'customers.created')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame(Customer::class, $audit->entity_type);
        $this->assertSame((string) $customer->id, $audit->entity_id);
    }

    #[Test]
    public function customer_validation_rejects_bad_input(): void
    {
        $admin = $this->confirmedAdmin();

        $this->asUser($admin)->post(route('customers.store'), [
            'name' => '',
            'email' => 'not-an-email',
        ])->assertSessionHasErrors(['name', 'email']);

        $this->asUser($admin)->post(route('customers.store'), [
            'name' => 'أ',
        ])->assertSessionHasErrors('name');

        $this->assertSame(0, Customer::query()->count());
    }

    #[Test]
    public function admin_can_update_customer_and_audit_records_old_and_new(): void
    {
        $admin = $this->confirmedAdmin();
        $customer = Customer::factory()->create(['name' => 'الاسم القديم', 'email' => 'old@scc.test']);

        $this->asUser($admin)->put(route('customers.update', $customer), [
            'name' => 'الاسم الجديد',
            'email' => 'new@scc.test',
            'phone' => '+967770000000',
        ])->assertRedirect();

        $customer->refresh();
        $this->assertSame('الاسم الجديد', $customer->name);
        $this->assertSame('new@scc.test', $customer->email);

        $audit = AuditLog::query()->where('action', 'customers.updated')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('الاسم القديم', $audit->old_values['name']);
        $this->assertSame('الاسم الجديد', $audit->new_values['name']);
        $this->assertSame('old@scc.test', $audit->old_values['email']);
    }

    #[Test]
    public function customer_index_supports_search_and_status_filter(): void
    {
        $admin = $this->confirmedAdmin();
        Customer::factory()->create(['name' => 'مؤسسة النور', 'status' => 'active']);
        Customer::factory()->create(['name' => 'شركة الهدى', 'status' => 'disabled']);

        $this->asUser($admin)->get(route('customers.index'))
            ->assertSee('مؤسسة النور')
            ->assertSee('شركة الهدى');

        $this->asUser($admin)->get(route('customers.index', ['q' => 'النور']))
            ->assertSee('مؤسسة النور')
            ->assertDontSee('شركة الهدى');

        $this->asUser($admin)->get(route('customers.index', ['status' => 'disabled']))
            ->assertSee('شركة الهدى')
            ->assertDontSee('مؤسسة النور');
    }

    #[Test]
    public function customer_status_transitions_follow_the_state_machine(): void
    {
        $admin = $this->confirmedAdmin();
        $customer = Customer::factory()->create(['status' => 'active']);

        // active → disabled (سبب إلزامي)
        $this->asUser($admin)->patch(route('customers.status', $customer), [
            'status' => 'disabled',
            'reason' => 'تعليق مؤقت لانتهاء العقد التجريبي',
        ])->assertRedirect();

        $customer->refresh();
        $this->assertSame('disabled', $customer->status);

        // disabled → active (إعادة تفعيل)
        $this->asUser($admin)->patch(route('customers.status', $customer), [
            'status' => 'active',
            'reason' => 'استئناف التعامل بعد سداد المستحقات',
        ])->assertRedirect();

        $customer->refresh();
        $this->assertSame('active', $customer->status);

        // active → archived (نهائي)
        $this->asUser($admin)->patch(route('customers.status', $customer), [
            'status' => 'archived',
            'reason' => 'إغلاق نهائي للعلاقة التجارية',
        ])->assertRedirect();

        $customer->refresh();
        $this->assertSame('archived', $customer->status);

        $audit = AuditLog::query()->where('action', 'customers.status_changed')->orderByDesc('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('active', $audit->old_values['status']);
        $this->assertSame('archived', $audit->new_values['status']);
        $this->assertSame('إغلاق نهائي للعلاقة التجارية', $audit->context['reason']);
    }

    #[Test]
    public function archived_customer_is_terminal_and_attempts_are_audited(): void
    {
        $admin = $this->confirmedAdmin();
        $customer = Customer::factory()->archived()->create();

        $this->asUser($admin)->patch(route('customers.status', $customer), [
            'status' => 'active',
            'reason' => 'محاولة إحياء عميل مؤرشف',
        ])->assertSessionHasErrors('status');

        $customer->refresh();
        $this->assertSame('archived', $customer->status);

        $audit = AuditLog::query()->where('action', 'customers.status_rejected')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('active', $audit->new_values['attempted']);
    }

    #[Test]
    public function status_change_requires_a_reason(): void
    {
        $admin = $this->confirmedAdmin();
        $customer = Customer::factory()->create(['status' => 'active']);

        $this->asUser($admin)->patch(route('customers.status', $customer), [
            'status' => 'disabled',
        ])->assertSessionHasErrors('reason');

        $customer->refresh();
        $this->assertSame('active', $customer->status);
    }

    #[Test]
    public function unknown_status_is_rejected(): void
    {
        $admin = $this->confirmedAdmin();
        $customer = Customer::factory()->create(['status' => 'active']);

        $this->asUser($admin)->patch(route('customers.status', $customer), [
            'status' => 'deleted',
            'reason' => 'محاولة حذف مقنعة عبر تغيير الحالة',
        ])->assertSessionHasErrors('status');

        $customer->refresh();
        $this->assertSame('active', $customer->status);
    }

    #[Test]
    public function customers_have_no_delete_route(): void
    {
        $admin = $this->confirmedAdmin();
        $customer = Customer::factory()->create();

        // المسار موجود بطرق أخرى → 405 Method Not Allowed يثبت عدم وجود DELETE
        $this->asUser($admin)->delete('/customers/'.$customer->id)->assertStatus(405);
    }

    #[Test]
    public function disabling_customer_does_not_delete_any_history(): void
    {
        $admin = $this->confirmedAdmin();
        $customer = Customer::factory()->create(['status' => 'active']);

        $this->asUser($admin)->patch(route('customers.status', $customer), [
            'status' => 'disabled',
            'reason' => 'تعطيل تجريبي',
        ])->assertRedirect();

        // السجل موجود بلا حذف ناعم أو فعلي
        $this->assertNull($customer->fresh()->deleted_at);
        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'status' => 'disabled']);
    }
}
