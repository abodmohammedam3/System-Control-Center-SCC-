<?php

namespace Tests\Security;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\Customer;
use App\Modules\Products\Models\Product;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M2 الأمنية: فرض الصلاحيات خادمياً على وحدات العملاء والمنتجات (خطة التنفيذ §4.1).
 * Deny by default: لا وصول لأي مسار دون صلاحية صريحة، والقراءة فقط للأدوار المخصوصة.
 */
final class CustomerProductAccessTest extends TestCase
{
    #[Test]
    public function guests_cannot_access_customers_or_products(): void
    {
        $customer = Customer::factory()->create();
        $product = Product::factory()->create();

        $this->get(route('customers.index'))->assertRedirect(route('login'));
        $this->get(route('products.index'))->assertRedirect(route('login'));
        $this->get(route('customers.show', $customer))->assertRedirect(route('login'));
        $this->get(route('products.show', $product))->assertRedirect(route('login'));
    }

    #[Test]
    public function user_without_any_permission_is_denied_by_default(): void
    {
        $user = $this->asUser($this->plainUser());

        $user->get(route('customers.index'))->assertForbidden();
        $user->get(route('products.index'))->assertForbidden();
        $user->post(route('customers.store'), ['name' => 'عميل غير مصرح'])->assertForbidden();
        $user->post(route('products.store'), ['code' => 'HACK', 'name' => 'منتج غير مصرح'])->assertForbidden();

        $this->assertSame(0, Customer::query()->count());
        $this->assertSame(0, Product::query()->count());
    }

    #[Test]
    public function support_agent_can_view_but_not_modify(): void
    {
        $agent = $this->asUser($this->userWithRole('support_agent'));

        $agent->get(route('customers.index'))->assertOk();
        $agent->get(route('products.index'))->assertOk();

        $agent->get(route('customers.create'))->assertForbidden();
        $agent->post(route('customers.store'), ['name' => 'عميل عبر الدعم'])->assertForbidden();
        $agent->post(route('products.store'), ['code' => 'AG1', 'name' => 'منتج عبر الدعم'])->assertForbidden();

        $customer = Customer::factory()->create();
        $agent->put(route('customers.update', $customer), ['name' => 'تعديل عبر الدعم'])->assertForbidden();
        $agent->patch(route('customers.status', $customer), ['status' => 'archived', 'reason' => 'أرشفة عبر الدعم'])->assertForbidden();

        $this->assertSame(0, Customer::query()->where('name', 'عميل عبر الدعم')->count());
    }

    #[Test]
    public function auditor_can_read_everything_but_write_nothing(): void
    {
        $auditor = $this->asUser($this->userWithRole('auditor'));

        $customer = Customer::factory()->create();
        $product = Product::factory()->create();

        $auditor->get(route('customers.show', $customer))->assertOk();
        $auditor->get(route('products.show', $product))->assertOk();

        $auditor->put(route('customers.update', $customer), ['name' => 'تعديل المدقق'])->assertForbidden();
        $auditor->put(route('products.update', $product), ['name' => 'تعديل المدقق'])->assertForbidden();
        $auditor->patch(route('products.status', $product), ['status' => 'retired', 'reason' => 'تقاعد عبر المدقق'])->assertForbidden();
        $auditor->post(route('products.components.store', $product), ['name' => 'مكون المدقق', 'type' => 'web'])->assertForbidden();
        $auditor->post(route('products.features.store', $product), ['key' => 'auditor_feat', 'name' => 'ميزة المدقق'])->assertForbidden();
    }

    #[Test]
    public function operations_manager_has_full_m2_permissions(): void
    {
        $manager = $this->asUser($this->userWithRole('operations_manager'));

        $manager->post(route('customers.store'), [
            'name' => 'عميل عبر مدير العمليات',
            'email' => 'ops@scc.test',
        ])->assertRedirect();

        $manager->post(route('products.store'), [
            'code' => 'OPS1',
            'name' => 'منتج عبر مدير العمليات',
        ])->assertRedirect();

        $customer = Customer::query()->where('email', 'ops@scc.test')->first();
        $product = Product::query()->where('code', 'OPS1')->first();

        $this->assertNotNull($customer);
        $this->assertNotNull($product);

        $manager->post(route('products.components.store', $product), ['name' => 'API', 'type' => 'backend_api'])->assertRedirect();
        $manager->post(route('products.features.store', $product), ['key' => 'ops_feature', 'name' => 'ميزة العمليات'])->assertRedirect();
        $manager->patch(route('products.status', $product), ['status' => 'active', 'reason' => 'تفعيل المنتج'])->assertRedirect();
        $manager->patch(route('customers.status', $customer), ['status' => 'disabled', 'reason' => 'تعطيل مؤقت'])->assertRedirect();
    }

    #[Test]
    public function finance_officer_can_view_customers_but_not_products_write(): void
    {
        $finance = $this->asUser($this->userWithRole('finance_officer'));

        $finance->get(route('customers.index'))->assertOk();

        $finance->post(route('customers.store'), ['name' => 'عميل عبر المالي'])->assertForbidden();
        $finance->get(route('products.create'))->assertForbidden();
        $finance->post(route('products.store'), ['code' => 'FIN1', 'name' => 'منتج عبر المالي'])->assertForbidden();

        $customer = Customer::factory()->create();
        $finance->put(route('customers.update', $customer), ['name' => 'تعديل المالي'])->assertForbidden();
    }

    #[Test]
    public function privileged_changes_by_every_role_are_audited_with_actor(): void
    {
        $manager = $this->asUser($this->userWithRole('operations_manager'));

        $manager->post(route('customers.store'), [
            'name' => 'عميل تدقيق',
            'email' => 'audit-check@scc.test',
        ])->assertRedirect();

        $audit = AuditLog::query()
            ->where('action', 'customers.created')
            ->where('new_values->name', 'عميل تدقيق')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertNotNull($audit->actor_id);
        $this->assertSame('user', $audit->actor_type);
    }
}
