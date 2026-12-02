<?php

namespace Tests\Feature\Installations;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\Customer;
use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\Product;
use Illuminate\Database\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M3 (خطة التنفيذ §8-M3، §4.4): معالج إنشاء التثبيت، UID فريد،
 * حالات التثبيت عبر آلة الحالة، وAudit كامل.
 * القواعد المفروضة خادمياً: لا تثبيت لعميل أو منتج غير نشط،
 * وتعليق تثبيت لا يؤثر على غيره.
 */
final class InstallationManagementTest extends TestCase
{
    #[Test]
    public function admin_can_create_installation_and_uid_is_generated_and_audited(): void
    {
        $admin = $this->confirmedAdmin();
        $customer = Customer::factory()->create(['status' => 'active']);
        $product = Product::factory()->create(['status' => 'active']);

        $this->asUser($admin)->post(route('installations.store'), [
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'name' => 'تثبيت نظام الفواتير — الرئيسي',
            'db_strategy' => 'shared_database',
            'heartbeat_interval_sec' => 300,
            'offline_after_missed' => 3,
        ])->assertRedirect();

        $installation = Installation::query()->where('name', 'تثبيت نظام الفواتير — الرئيسي')->first();
        $this->assertNotNull($installation);
        $this->assertSame('pending_activation', $installation->status);
        $this->assertNotEmpty($installation->uid);
        $this->assertSame($customer->id, $installation->customer_id);
        $this->assertSame($product->id, $installation->product_id);
        $this->assertNull($installation->activated_at);

        // UID فريد عبر التثبيتات كلها
        $this->assertSame(1, Installation::query()->where('uid', $installation->uid)->count());

        $audit = AuditLog::query()->where('action', 'installations.created')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame(Installation::class, $audit->entity_type);
        $this->assertSame((string) $installation->id, $audit->entity_id);
        $this->assertSame($installation->uid, $audit->new_values['uid']);
    }

    #[Test]
    public function uid_is_unique_across_installations(): void
    {
        $installation = Installation::factory()->create();

        $this->expectException(UniqueConstraintViolationException::class);

        // uid ليس mass-assignable عمداً — يولَّد في CreateInstallationAction فقط،
        // لذا الإدراج المكرر هنا يستخدم forceFill على نسخة نموذج لمحاكاة تعارض القيد على مستوى قاعدة البيانات
        (new Installation)->forceFill([
            'uid' => $installation->uid,
            'customer_id' => $installation->customer_id,
            'product_id' => $installation->product_id,
            'name' => 'تثبيت مكرر UID',
        ])->save();
    }

    #[Test]
    public function installation_cannot_be_created_for_inactive_customer(): void
    {
        $admin = $this->confirmedAdmin();
        $product = Product::factory()->create(['status' => 'active']);

        foreach (['disabled', 'archived'] as $customerStatus) {
            $customer = Customer::factory()->create(['status' => $customerStatus]);

            $this->asUser($admin)->post(route('installations.store'), [
                'customer_id' => $customer->id,
                'product_id' => $product->id,
                'name' => "تثبيت لعميل {$customerStatus}",
                'db_strategy' => 'shared_database',
            ])->assertSessionHasErrors('customer_id');
        }

        $this->assertSame(0, Installation::query()->count());
    }

    #[Test]
    public function installation_cannot_be_created_for_inactive_product(): void
    {
        $admin = $this->confirmedAdmin();
        $customer = Customer::factory()->create(['status' => 'active']);

        foreach (['draft', 'retired'] as $productStatus) {
            $product = Product::factory()->create(['status' => $productStatus]);

            $this->asUser($admin)->post(route('installations.store'), [
                'customer_id' => $customer->id,
                'product_id' => $product->id,
                'name' => "تثبيت لمنتج {$productStatus}",
                'db_strategy' => 'shared_database',
            ])->assertSessionHasErrors('product_id');
        }

        $this->assertSame(0, Installation::query()->count());
    }

    #[Test]
    public function wizard_form_lists_only_active_customers_and_products(): void
    {
        $admin = $this->confirmedAdmin();
        $activeCustomer = Customer::factory()->create(['name' => 'عميل نشط', 'status' => 'active']);
        Customer::factory()->create(['name' => 'عميل معطل', 'status' => 'disabled']);
        $activeProduct = Product::factory()->create(['name' => 'منتج نشط', 'status' => 'active']);
        Product::factory()->create(['name' => 'منتج مسودة', 'status' => 'draft']);

        $response = $this->asUser($admin)->get(route('installations.create'));
        $response->assertSee('عميل نشط')->assertSee('منتج نشط');
        $response->assertDontSee('عميل معطل')->assertDontSee('منتج مسودة');
    }

    #[Test]
    public function multiple_installations_for_same_product_with_different_environments(): void
    {
        // معيار قبول M3: عدة تثبيتات للمنتج الواحد ببيئات مختلفة
        $admin = $this->confirmedAdmin();
        $customer = Customer::factory()->create(['status' => 'active']);
        $product = Product::factory()->create(['status' => 'active']);

        $this->asUser($admin)->post(route('installations.store'), [
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'name' => 'تثبيت تجريبي مشترك',
            'db_strategy' => 'shared_database',
        ])->assertRedirect();

        $this->asUser($admin)->post(route('installations.store'), [
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'name' => 'تثبيت إنتاج مستقل',
            'db_strategy' => 'database_per_tenant',
            'tenant_id' => 'tenant-prod-01',
        ])->assertRedirect();

        $this->assertSame(2, Installation::query()->where('product_id', $product->id)->count());
        $this->assertSame(
            1,
            Installation::query()->where('product_id', $product->id)->where('db_strategy', 'database_per_tenant')->whereNotNull('tenant_id')->count(),
        );
    }

    #[Test]
    public function tenant_id_is_required_for_database_per_tenant_on_update(): void
    {
        $admin = $this->confirmedAdmin();
        $installation = Installation::factory()->create(['db_strategy' => 'shared_database']);

        $this->asUser($admin)->put(route('installations.update', $installation), [
            'name' => $installation->name,
            'db_strategy' => 'database_per_tenant',
            'tenant_id' => '',
            'heartbeat_interval_sec' => 300,
            'offline_after_missed' => 3,
        ])->assertSessionHasErrors('tenant_id');

        $this->asUser($admin)->put(route('installations.update', $installation), [
            'name' => 'تثبيت معدل',
            'db_strategy' => 'database_per_tenant',
            'tenant_id' => 'tenant-42',
            'heartbeat_interval_sec' => 120,
            'offline_after_missed' => 5,
        ])->assertRedirect();

        $installation->refresh();
        $this->assertSame('database_per_tenant', $installation->db_strategy);
        $this->assertSame('tenant-42', $installation->tenant_id);
        $this->assertSame(120, $installation->heartbeat_interval_sec);

        $audit = AuditLog::query()->where('action', 'installations.updated')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('shared_database', $audit->old_values['db_strategy']);
        $this->assertSame('database_per_tenant', $audit->new_values['db_strategy']);
    }

    #[Test]
    public function installation_index_supports_search_and_filters(): void
    {
        $admin = $this->confirmedAdmin();
        $customerA = Customer::factory()->create(['name' => 'مؤسسة النور']);
        $customerB = Customer::factory()->create(['name' => 'شركة الهدى']);
        $installationA = Installation::factory()->create([
            'customer_id' => $customerA->id,
            'name' => 'تثبيت النور الرئيسي',
            'status' => 'active',
        ]);
        Installation::factory()->create([
            'customer_id' => $customerB->id,
            'name' => 'تثبيت الهدى الفرعي',
            'status' => 'suspended',
        ]);

        $this->asUser($admin)->get(route('installations.index'))
            ->assertSee('تثبيت النور الرئيسي')
            ->assertSee('تثبيت الهدى الفرعي');

        $this->asUser($admin)->get(route('installations.index', ['q' => 'النور']))
            ->assertSee('تثبيت النور الرئيسي')
            ->assertDontSee('تثبيت الهدى الفرعي');

        $this->asUser($admin)->get(route('installations.index', ['status' => 'suspended']))
            ->assertSee('تثبيت الهدى الفرعي')
            ->assertDontSee('تثبيت النور الرئيسي');

        $this->asUser($admin)->get(route('installations.index', ['customer' => $customerA->id]))
            ->assertSee($installationA->uid)
            ->assertDontSee('تثبيت الهدى الفرعي');
    }

    #[Test]
    public function installation_status_transitions_follow_the_state_machine(): void
    {
        $admin = $this->confirmedAdmin();
        $installation = Installation::factory()->create(['status' => 'pending_activation']);

        // pending_activation → active (تفعيل يدوي من المدير — الترخيص يشترط في M4)
        $this->asUser($admin)->patch(route('installations.status', $installation), [
            'status' => 'active',
            'reason' => 'تفعيل بعد اكتمال التجهيز والتثبيت الميداني',
        ])->assertRedirect();

        $installation->refresh();
        $this->assertSame('active', $installation->status);
        $this->assertNotNull($installation->activated_at);

        // active → suspended (سبب إلزامي ومحفوظ)
        $this->asUser($admin)->patch(route('installations.status', $installation), [
            'status' => 'suspended',
            'reason' => 'تعليق مؤقت بطلب العميل لحين سداد المستحقات',
        ])->assertRedirect();

        $installation->refresh();
        $this->assertSame('suspended', $installation->status);
        $this->assertNotNull($installation->suspended_at);
        $this->assertSame('تعليق مؤقت بطلب العميل لحين سداد المستحقات', $installation->suspend_reason);

        // suspended → active (استئناف وتنظيف حقول التعليق)
        $this->asUser($admin)->patch(route('installations.status', $installation), [
            'status' => 'active',
            'reason' => 'استئناف بعد سداد المستحقات',
        ])->assertRedirect();

        $installation->refresh();
        $this->assertSame('active', $installation->status);
        $this->assertNull($installation->suspend_reason);

        // active → maintenance مع مهلة اختيارية
        $this->asUser($admin)->patch(route('installations.status', $installation), [
            'status' => 'maintenance',
            'reason' => 'نافذة صيانة دورية للبنية التحتية',
            'maintenance_until' => now()->addDays(2)->format('Y-m-d H:i:s'),
        ])->assertRedirect();

        $installation->refresh();
        $this->assertSame('maintenance', $installation->status);
        $this->assertNotNull($installation->maintenance_started_at);
        $this->assertNotNull($installation->maintenance_until);

        // maintenance → active
        $this->asUser($admin)->patch(route('installations.status', $installation), [
            'status' => 'active',
            'reason' => 'انتهاء نافذة الصيانة بنجاح',
        ])->assertRedirect();

        $installation->refresh();
        $this->assertSame('active', $installation->status);
        $this->assertNull($installation->maintenance_reason);

        // active → archived (نهائي)
        $this->asUser($admin)->patch(route('installations.status', $installation), [
            'status' => 'archived',
            'reason' => 'إنهاء العقد وفصل التثبيت نهائياً',
        ])->assertRedirect();

        $installation->refresh();
        $this->assertSame('archived', $installation->status);

        $audit = AuditLog::query()->where('action', 'installations.status_changed')->orderByDesc('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('active', $audit->old_values['status']);
        $this->assertSame('archived', $audit->new_values['status']);
        $this->assertSame('إنهاء العقد وفصل التثبيت نهائياً', $audit->context['reason']);
    }

    #[Test]
    public function invalid_transitions_are_rejected_and_audited(): void
    {
        $admin = $this->confirmedAdmin();
        $installation = Installation::factory()->create(['status' => 'pending_activation']);

        // pending_activation → suspended غير مسجل
        $this->asUser($admin)->patch(route('installations.status', $installation), [
            'status' => 'suspended',
            'reason' => 'محاولة تعليق تثبيت لم يُفعّل بعد',
        ])->assertSessionHasErrors('status');

        $installation->refresh();
        $this->assertSame('pending_activation', $installation->status);

        $audit = AuditLog::query()->where('action', 'installations.status_rejected')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('pending_activation', $audit->old_values['status']);
        $this->assertSame('suspended', $audit->new_values['attempted']);

        // الحالة expired لا تُطبق يدوياً — تديرها آلة التراخيص في M4
        $this->asUser($admin)->patch(route('installations.status', $installation), [
            'status' => 'expired',
            'reason' => 'محاولة انتهاء يدوي',
        ])->assertSessionHasErrors('status');
    }

    #[Test]
    public function archived_installation_is_terminal(): void
    {
        $admin = $this->confirmedAdmin();
        $installation = Installation::factory()->archived()->create();

        $this->asUser($admin)->patch(route('installations.status', $installation), [
            'status' => 'active',
            'reason' => 'محاولة إحياء تثبيت مؤرشف',
        ])->assertSessionHasErrors('status');

        $installation->refresh();
        $this->assertSame('archived', $installation->status);
    }

    #[Test]
    public function suspending_one_installation_does_not_affect_others(): void
    {
        $admin = $this->confirmedAdmin();
        $customer = Customer::factory()->create(['status' => 'active']);
        $product = Product::factory()->create(['status' => 'active']);
        $suspended = Installation::factory()->active()->create([
            'customer_id' => $customer->id,
            'product_id' => $product->id,
        ]);
        $untouched = Installation::factory()->active()->create([
            'customer_id' => $customer->id,
            'product_id' => $product->id,
        ]);

        $this->asUser($admin)->patch(route('installations.status', $suspended), [
            'status' => 'suspended',
            'reason' => 'تعليق تثبيت واحد فقط',
        ])->assertRedirect();

        $suspended->refresh();
        $untouched->refresh();

        $this->assertSame('suspended', $suspended->status);
        $this->assertSame('active', $untouched->status);
        $this->assertNull($untouched->suspended_at);
    }

    #[Test]
    public function reason_is_mandatory_for_status_changes(): void
    {
        $admin = $this->confirmedAdmin();
        $installation = Installation::factory()->active()->create();

        $this->asUser($admin)->patch(route('installations.status', $installation), [
            'status' => 'suspended',
            'reason' => '',
        ])->assertSessionHasErrors('reason');

        $installation->refresh();
        $this->assertSame('active', $installation->status);
    }

    #[Test]
    public function installation_validation_rejects_bad_input(): void
    {
        $admin = $this->confirmedAdmin();
        $customer = Customer::factory()->create();
        $product = Product::factory()->create();

        $this->asUser($admin)->post(route('installations.store'), [
            'customer_id' => $customer->id,
            'product_id' => $product->id,
            'name' => '',
            'db_strategy' => 'not_a_strategy',
            'heartbeat_interval_sec' => 10,
            'offline_after_missed' => 0,
        ])->assertSessionHasErrors(['name', 'db_strategy', 'heartbeat_interval_sec', 'offline_after_missed']);

        $this->asUser($admin)->post(route('installations.store'), [
            'customer_id' => 'does-not-exist',
            'product_id' => $product->id,
            'name' => 'اسم صالح',
            'db_strategy' => 'shared_database',
        ])->assertSessionHasErrors('customer_id');

        $this->assertSame(0, Installation::query()->count());
    }

    #[Test]
    public function plain_user_cannot_access_installations(): void
    {
        $user = $this->plainUser();
        $installation = Installation::factory()->create();

        $this->asUser($user)->get(route('installations.index'))->assertForbidden();
        $this->asUser($user)->get(route('installations.create'))->assertForbidden();
        $this->asUser($user)->post(route('installations.store'), [
            'customer_id' => $installation->customer_id,
            'product_id' => $installation->product_id,
            'name' => 'اسم',
        ])->assertForbidden();
        $this->asUser($user)->get(route('installations.show', $installation))->assertForbidden();
    }

    #[Test]
    public function support_agent_is_read_only_on_installations(): void
    {
        $agent = $this->userWithRole('support_agent');
        $installation = Installation::factory()->create();

        // قراءة مسموحة
        $this->asUser($agent)->get(route('installations.index'))->assertOk();
        $this->asUser($agent)->get(route('installations.show', $installation))->assertOk();

        // تعديل مرفوض خادمياً
        $this->asUser($agent)->post(route('installations.store'), [
            'customer_id' => $installation->customer_id,
            'product_id' => $installation->product_id,
            'name' => 'تثبيت من الدعم',
        ])->assertForbidden();

        $this->asUser($agent)->put(route('installations.update', $installation), [
            'name' => 'اسم معدل',
            'db_strategy' => 'shared_database',
            'heartbeat_interval_sec' => 300,
            'offline_after_missed' => 3,
        ])->assertForbidden();

        $this->asUser($agent)->patch(route('installations.status', $installation), [
            'status' => 'suspended',
            'reason' => 'تعليق من الدعم دون صلاحية',
        ])->assertForbidden();
    }

    #[Test]
    public function finance_officer_can_view_installations_but_not_modify(): void
    {
        $officer = $this->userWithRole('finance_officer');
        $installation = Installation::factory()->create();

        $this->asUser($officer)->get(route('installations.index'))->assertOk();

        $this->asUser($officer)->patch(route('installations.status', $installation), [
            'status' => 'suspended',
            'reason' => 'محاولة تعديل من المالي',
        ])->assertForbidden();
    }
}
