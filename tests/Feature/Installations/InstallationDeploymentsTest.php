<?php

namespace Tests\Feature\Installations;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Installations\Models\Deployment;
use App\Modules\Installations\Models\Installation;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductComponent;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M3 (خطة التنفيذ §8-M3، §4.4): Deployments تحدد المكون ونوع الاستضافة
 * والعزل وBase URL والإصدار والحالة — لا يُفترض أن جميع مكونات المنتج
 * على الخادم نفسه. آلة حالة النشر عبر Actions فقط مع Audit كامل.
 */
final class InstallationDeploymentsTest extends TestCase
{
    private function createActiveProductWithComponents(): Product
    {
        $product = Product::factory()->create(['status' => 'active', 'name' => 'نظام إدارة المتاجر']);
        ProductComponent::factory()->create(['product_id' => $product->id, 'name' => 'API الخادم', 'type' => 'backend_api']);
        ProductComponent::factory()->create(['product_id' => $product->id, 'name' => 'بوابة الويب', 'type' => 'web']);
        ProductComponent::factory()->create(['product_id' => $product->id, 'name' => 'تطبيق الأندرويد', 'type' => 'android']);

        return $product;
    }

    #[Test]
    public function admin_can_add_deployment_and_it_starts_as_planned(): void
    {
        $admin = $this->confirmedAdmin();
        $product = $this->createActiveProductWithComponents();
        $installation = Installation::factory()->active()->create(['product_id' => $product->id]);
        $component = ProductComponent::query()->where('product_id', $product->id)->where('type', 'backend_api')->first();

        $this->asUser($admin)->post(route('installations.deployments.store', $installation), [
            'component_id' => $component->id,
            'hosting_type' => 'customer_hosted',
            'isolation' => 'dedicated_environment',
            'base_url' => 'https://api.customer.example.com',
            'version' => '1.0.0',
        ])->assertRedirect();

        $deployment = Deployment::query()->where('installation_id', $installation->id)->first();
        $this->assertNotNull($deployment);
        $this->assertSame('planned', $deployment->status);
        $this->assertSame('customer_hosted', $deployment->hosting_type);
        $this->assertSame('dedicated_environment', $deployment->isolation);
        $this->assertSame('https://api.customer.example.com', $deployment->base_url);

        $audit = AuditLog::query()->where('action', 'deployments.created')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame(Deployment::class, $audit->entity_type);
        $this->assertSame((string) $deployment->id, $audit->entity_id);
        $this->assertSame($component->name, $audit->new_values['component_name']);
    }

    #[Test]
    public function deployment_component_must_belong_to_installation_product(): void
    {
        $admin = $this->confirmedAdmin();
        $product = $this->createActiveProductWithComponents();
        $installation = Installation::factory()->active()->create(['product_id' => $product->id]);

        // مكون من منتج آخر
        $foreignComponent = ProductComponent::factory()->create(['name' => 'مكون منتج أجنبي']);

        $this->asUser($admin)->post(route('installations.deployments.store', $installation), [
            'component_id' => $foreignComponent->id,
            'hosting_type' => 'customer_hosted',
            'isolation' => 'shared_environment',
        ])->assertSessionHasErrors('component_id');

        $this->assertSame(0, Deployment::query()->count());
    }

    #[Test]
    public function same_product_can_have_multiple_deployments_on_different_environments(): void
    {
        $admin = $this->confirmedAdmin();
        $product = $this->createActiveProductWithComponents();
        $api = ProductComponent::query()->where('product_id', $product->id)->where('type', 'backend_api')->first();
        $web = ProductComponent::query()->where('product_id', $product->id)->where('type', 'web')->first();

        // تثبيت الإنتاج: API لدى العميل معزول، وبوابة الويب لدى المزود مشتركة
        $production = Installation::factory()->active()->create([
            'product_id' => $product->id,
            'name' => 'تثبيت الإنتاج',
        ]);

        $this->asUser($admin)->post(route('installations.deployments.store', $production), [
            'component_id' => $api->id,
            'hosting_type' => 'customer_hosted',
            'isolation' => 'dedicated_environment',
            'base_url' => 'https://api.customer.example.com',
        ])->assertRedirect();

        $this->asUser($admin)->post(route('installations.deployments.store', $production), [
            'component_id' => $web->id,
            'hosting_type' => 'provider_hosted',
            'isolation' => 'shared_environment',
            'base_url' => 'https://web.provider.example.com',
        ])->assertRedirect();

        $this->assertSame(2, Deployment::query()->where('installation_id', $production->id)->count());
        $this->assertSame(
            1,
            Deployment::query()->where('installation_id', $production->id)->where('hosting_type', 'customer_hosted')->count(),
        );
        $this->assertSame(
            1,
            Deployment::query()->where('installation_id', $production->id)->where('hosting_type', 'provider_hosted')->count(),
        );
    }

    #[Test]
    public function deployment_status_transitions_follow_the_state_machine(): void
    {
        $admin = $this->confirmedAdmin();
        $product = $this->createActiveProductWithComponents();
        $installation = Installation::factory()->active()->create(['product_id' => $product->id]);
        $deployment = Deployment::factory()->create([
            'installation_id' => $installation->id,
            'component_id' => ProductComponent::query()->where('product_id', $product->id)->first()->id,
            'status' => 'planned',
        ]);

        // planned → deployed
        $this->asUser($admin)->patch(route('installations.deployments.status', [$installation, $deployment]), [
            'status' => 'deployed',
            'reason' => 'أكمل فريق العميل النشر وأبلغ بالنجاح',
        ])->assertRedirect();

        $deployment->refresh();
        $this->assertSame('deployed', $deployment->status);

        // deployed → degraded
        $this->asUser($admin)->patch(route('installations.deployments.status', [$installation, $deployment]), [
            'status' => 'degraded',
            'reason' => 'تجاوز زمن الاستجابة الحد المتفق عليه',
        ])->assertRedirect();

        $deployment->refresh();
        $this->assertSame('degraded', $deployment->status);

        // degraded → offline
        $this->asUser($admin)->patch(route('installations.deployments.status', [$installation, $deployment]), [
            'status' => 'offline',
            'reason' => 'انقطاع الخدمة الكامل لدى العميل',
        ])->assertRedirect();

        $deployment->refresh();
        $this->assertSame('offline', $deployment->status);

        // offline → deployed (عودة الخدمة)
        $this->asUser($admin)->patch(route('installations.deployments.status', [$installation, $deployment]), [
            'status' => 'deployed',
            'reason' => 'عودة الخدمة بعد معالجة الانقطاع',
        ])->assertRedirect();

        $deployment->refresh();
        $this->assertSame('deployed', $deployment->status);

        // deployed → decommissioned (نهائي)
        $this->asUser($admin)->patch(route('installations.deployments.status', [$installation, $deployment]), [
            'status' => 'decommissioned',
            'reason' => 'فك النشر بناءً على قرار إيقاف المكون',
        ])->assertRedirect();

        $deployment->refresh();
        $this->assertSame('decommissioned', $deployment->status);

        $audit = AuditLog::query()->where('action', 'deployments.status_changed')->orderByDesc('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('deployed', $audit->old_values['status']);
        $this->assertSame('decommissioned', $audit->new_values['status']);
        $this->assertSame('فك النشر بناءً على قرار إيقاف المكون', $audit->context['reason']);
    }

    #[Test]
    public function invalid_deployment_transitions_are_rejected_and_audited(): void
    {
        $admin = $this->confirmedAdmin();
        $installation = Installation::factory()->active()->create();
        $deployment = Deployment::factory()->create([
            'installation_id' => $installation->id,
            'status' => 'planned',
        ]);

        // planned → offline غير مسجل
        $this->asUser($admin)->patch(route('installations.deployments.status', [$installation, $deployment]), [
            'status' => 'offline',
            'reason' => 'محاولة تخطي تسجيل النشر',
        ])->assertSessionHasErrors('status');

        $deployment->refresh();
        $this->assertSame('planned', $deployment->status);

        $audit = AuditLog::query()->where('action', 'deployments.status_rejected')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('planned', $audit->old_values['status']);
        $this->assertSame('offline', $audit->new_values['attempted']);
    }

    #[Test]
    public function decommissioned_deployment_is_terminal_and_immutable(): void
    {
        $admin = $this->confirmedAdmin();
        $product = $this->createActiveProductWithComponents();
        $installation = Installation::factory()->active()->create(['product_id' => $product->id]);
        $deployment = Deployment::factory()->decommissioned()->create([
            'installation_id' => $installation->id,
            'component_id' => ProductComponent::query()->where('product_id', $product->id)->first()->id,
        ]);

        $this->asUser($admin)->patch(route('installations.deployments.status', [$installation, $deployment]), [
            'status' => 'deployed',
            'reason' => 'محاولة إعادة نشر مكون مفكك',
        ])->assertSessionHasErrors('status');

        $this->asUser($admin)->put(route('installations.deployments.update', [$installation, $deployment]), [
            'component_id' => $deployment->component_id,
            'hosting_type' => 'provider_hosted',
            'isolation' => 'shared_environment',
        ])->assertSessionHasErrors('deployment');

        $deployment->refresh();
        $this->assertSame('decommissioned', $deployment->status);
    }

    #[Test]
    public function deployment_can_be_updated_with_audit(): void
    {
        $admin = $this->confirmedAdmin();
        $product = $this->createActiveProductWithComponents();
        $installation = Installation::factory()->active()->create(['product_id' => $product->id]);
        $api = ProductComponent::query()->where('product_id', $product->id)->where('type', 'backend_api')->first();
        $web = ProductComponent::query()->where('product_id', $product->id)->where('type', 'web')->first();
        $deployment = Deployment::factory()->create([
            'installation_id' => $installation->id,
            'component_id' => $api->id,
            'hosting_type' => 'customer_hosted',
            'status' => 'deployed',
        ]);

        $this->asUser($admin)->put(route('installations.deployments.update', [$installation, $deployment]), [
            'component_id' => $web->id,
            'hosting_type' => 'provider_hosted',
            'isolation' => 'dedicated_environment',
            'base_url' => 'https://new-url.example.com',
            'version' => '1.1.0',
        ])->assertRedirect();

        $deployment->refresh();
        $this->assertSame($web->id, $deployment->component_id);
        $this->assertSame('provider_hosted', $deployment->hosting_type);
        $this->assertSame('https://new-url.example.com', $deployment->base_url);
        $this->assertSame('1.1.0', $deployment->version);

        $audit = AuditLog::query()->where('action', 'deployments.updated')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('customer_hosted', $audit->old_values['hosting_type']);
        $this->assertSame('provider_hosted', $audit->new_values['hosting_type']);
    }

    #[Test]
    public function deployment_validation_rejects_bad_input(): void
    {
        $admin = $this->confirmedAdmin();
        $product = $this->createActiveProductWithComponents();
        $installation = Installation::factory()->active()->create(['product_id' => $product->id]);
        $component = ProductComponent::query()->where('product_id', $product->id)->first();

        $this->asUser($admin)->post(route('installations.deployments.store', $installation), [
            'component_id' => $component->id,
            'hosting_type' => 'some_random_hosting',
            'isolation' => 'not_valid_isolation',
            'base_url' => 'not-a-url',
        ])->assertSessionHasErrors(['hosting_type', 'isolation', 'base_url']);

        $this->assertSame(0, Deployment::query()->count());
    }

    #[Test]
    public function support_agent_can_view_deployments_but_not_modify(): void
    {
        $agent = $this->userWithRole('support_agent');
        $installation = Installation::factory()->active()->create();
        $deployment = Deployment::factory()->create([
            'installation_id' => $installation->id,
            'status' => 'planned',
        ]);

        $this->asUser($agent)->get(route('installations.show', $installation))->assertOk();

        $this->asUser($agent)->post(route('installations.deployments.store', $installation), [
            'component_id' => $deployment->component_id,
            'hosting_type' => 'customer_hosted',
            'isolation' => 'shared_environment',
        ])->assertForbidden();

        $this->asUser($agent)->patch(route('installations.deployments.status', [$installation, $deployment]), [
            'status' => 'deployed',
            'reason' => 'تعليم النشر من الدعم',
        ])->assertForbidden();
    }

    #[Test]
    public function reason_is_mandatory_for_deployment_status_changes(): void
    {
        $admin = $this->confirmedAdmin();
        $installation = Installation::factory()->active()->create();
        $deployment = Deployment::factory()->create(['installation_id' => $installation->id]);

        $this->asUser($admin)->patch(route('installations.deployments.status', [$installation, $deployment]), [
            'status' => 'deployed',
            'reason' => '',
        ])->assertSessionHasErrors('reason');

        $deployment->refresh();
        $this->assertSame('planned', $deployment->status);
    }
}
