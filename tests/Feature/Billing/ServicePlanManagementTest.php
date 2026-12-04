<?php

namespace Tests\Feature\Billing;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Billing\Models\FinancialEvent;
use App\Modules\Billing\Models\ServicePlan;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M5 — خطط الخدمة والأسعار (خطة التنفيذ §4.6-1، §8-M5):
 * CRUD عبر Actions فقط، آلة الحالة draft→active→retired (نهائي)،
 * Deny-by-default، Audit والسجل المالي لكل عملية، لا مسارات حذف.
 */
final class ServicePlanManagementTest extends TestCase
{
    #[Test]
    public function finance_officer_creates_plan_as_draft_with_audit_and_event(): void
    {
        $finance = $this->userWithRole('finance_officer');

        $response = $this->asUser($finance)->post(route('billing.plans.store'), [
            'code' => 'PLAN-MONTHLY',
            'name' => 'اشتراك شهري',
            'unit_price' => '1500.00',
            'currency' => 'SAR',
            'billing_period' => 'monthly',
        ]);

        $response->assertRedirect(route('billing.plans.show', ServicePlan::query()->firstOrFail()));

        $plan = ServicePlan::query()->where('code', 'PLAN-MONTHLY')->firstOrFail();
        $this->assertSame('draft', $plan->status);
        $this->assertSame('1500.00', (string) $plan->unit_price);
        $this->assertSame('SAR', $plan->currency);

        $this->assertNotNull(
            AuditLog::query()->where('action', 'billing.plans.created')->where('entity_id', (string) $plan->id)->first()
        );
        $this->assertNotNull(
            FinancialEvent::query()->forEntity('service_plan', (string) $plan->id)->where('type', 'plan_created')->first()
        );
    }

    #[Test]
    public function duplicate_plan_code_is_rejected(): void
    {
        $finance = $this->userWithRole('finance_officer');
        ServicePlan::factory()->create(['code' => 'PLAN-DUP']);

        $this->asUser($finance)->post(route('billing.plans.store'), [
            'code' => 'PLAN-DUP',
            'name' => 'خطة مكررة',
            'unit_price' => '100',
            'billing_period' => 'monthly',
        ])->assertSessionHasErrors('code');
    }

    #[Test]
    public function plan_update_audited_and_price_snapshot_rule_documented(): void
    {
        $finance = $this->userWithRole('finance_officer');
        $plan = ServicePlan::factory()->create(['status' => 'active', 'unit_price' => '500.00']);

        $this->asUser($finance)->put(route('billing.plans.update', $plan), [
            'name' => 'خطة معدلة',
            'unit_price' => '750.00',
            'billing_period' => 'annual',
        ])->assertRedirect();

        $plan->refresh();
        $this->assertSame('750.00', (string) $plan->unit_price);
        $this->assertNotNull(AuditLog::query()->where('action', 'billing.plans.updated')->where('entity_id', (string) $plan->id)->first());
        $this->assertNotNull(FinancialEvent::query()->forEntity('service_plan', (string) $plan->id)->where('type', 'plan_updated')->first());
    }

    #[Test]
    public function retired_plan_is_final_and_rejected_transitions_are_logged(): void
    {
        $finance = $this->userWithRole('finance_officer');
        $plan = ServicePlan::factory()->create(['status' => 'active']);

        // active → retired مسموح
        $this->asUser($finance)->patch(route('billing.plans.status', $plan), [
            'status' => 'retired',
            'reason' => 'أوقفنا البيع',
        ])->assertRedirect();

        $plan->refresh();
        $this->assertSame('retired', $plan->status);

        // retired → active مرفوض ويُسجل
        $this->asUser($finance)->patch(route('billing.plans.status', $plan), [
            'status' => 'active',
            'reason' => 'محاولة إعادة بيع',
        ])->assertSessionHasErrors('status');

        $plan->refresh();
        $this->assertSame('retired', $plan->status);
        $this->assertNotNull(FinancialEvent::query()->forEntity('service_plan', (string) $plan->id)->where('type', 'plan_status_rejected')->first());
        $this->assertNotNull(AuditLog::query()->where('action', 'billing.plans.status_rejected')->where('entity_id', (string) $plan->id)->first());
    }

    #[Test]
    public function no_delete_routes_exist_for_plans(): void
    {
        $finance = $this->userWithRole('finance_officer');
        $plan = ServicePlan::factory()->create();

        $this->asUser($finance)->delete(route('billing.plans.show', $plan))->assertStatus(405);
        $this->assertNotNull(ServicePlan::query()->find($plan->id));
    }

    #[Test]
    public function permission_matrix_enforced_for_plans(): void
    {
        $plan = ServicePlan::factory()->create();

        // بلا صلاحيات → مرفوض على كل شيء
        $plain = $this->plainUser();
        $this->asUser($plain)->get(route('billing.plans.index'))->assertStatus(403);
        $this->asUser($plain)->get(route('billing.plans.create'))->assertStatus(403);
        $this->asUser($plain)->post(route('billing.plans.store'), [])->assertStatus(403);
        $this->asUser($plain)->get(route('billing.plans.show', $plan))->assertStatus(403);

        // موظف الدعم بلا صلاحيات مالية إطلاقاً (§9.2)
        $support = $this->userWithRole('support_agent', 'billing-support@test.local');
        $this->asUser($support)->get(route('billing.plans.index'))->assertStatus(403);
        $this->asUser($support)->post(route('billing.plans.store'), [])->assertStatus(403);

        // مدير العمليات قراءة فقط (ADR-020)
        $manager = $this->userWithRole('operations_manager', 'billing-manager@test.local');
        $this->asUser($manager)->get(route('billing.plans.index'))->assertOk();
        $this->asUser($manager)->get(route('billing.plans.show', $plan))->assertOk();
        $this->asUser($manager)->post(route('billing.plans.store'), [])->assertStatus(403);
        $this->asUser($manager)->put(route('billing.plans.update', $plan), [])->assertStatus(403);
        $this->asUser($manager)->patch(route('billing.plans.status', $plan), [])->assertStatus(403);

        // المدقق قراءة فقط
        $auditor = $this->userWithRole('auditor', 'billing-auditor@test.local');
        $this->asUser($auditor)->get(route('billing.plans.index'))->assertOk();
        $this->asUser($auditor)->post(route('billing.plans.store'), [])->assertStatus(403);

        // المسؤول المالي كل الصلاحيات المالية
        $finance = $this->userWithRole('finance_officer');
        $this->asUser($finance)->get(route('billing.plans.index'))->assertOk();
        $this->asUser($finance)->get(route('billing.plans.create'))->assertOk();
    }
}
