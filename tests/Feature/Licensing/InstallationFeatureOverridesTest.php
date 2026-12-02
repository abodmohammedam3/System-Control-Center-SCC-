<?php

namespace Tests\Feature\Licensing;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\Customer;
use App\Modules\Features\Models\InstallationFeature;
use App\Modules\Features\Services\EffectiveFeatures;
use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Models\License;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductFeature;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * M4 — تجاوزات الميزات عبر HTTP (خطة التنفيذ §4.3، FR-FEAT-002، مواصفات البناء §9.1):
 * تعريف الميزة بمفتاح ثابت داخل المنتج، الربط بالتثبيت، دعم default وoverride،
 * وانعكاس التجاوز في لقطة الميزات داخل الترخيص الموقّع التالي — والفرض خادميًا.
 */
final class InstallationFeatureOverridesTest extends TestCase
{
    private function installationWithFeatures(): array
    {
        $product = Product::factory()->create(['status' => 'active']);
        $alwaysOn = ProductFeature::factory()->create([
            'product_id' => $product->id,
            'key' => 'dashboard',
            'name' => 'لوحة التحكم',
            'default_enabled' => true,
        ]);
        $alwaysOff = ProductFeature::factory()->create([
            'product_id' => $product->id,
            'key' => 'advanced_reports',
            'name' => 'التقارير المتقدمة',
            'default_enabled' => false,
        ]);

        $installation = Installation::factory()->active()->create([
            'customer_id' => Customer::factory()->create(['status' => 'active'])->id,
            'product_id' => $product->id,
        ]);

        return [$installation, $alwaysOn, $alwaysOff];
    }

    #[Test]
    public function defaults_apply_without_overrides(): void
    {
        [$installation, $alwaysOn, $alwaysOff] = $this->installationWithFeatures();

        $effective = EffectiveFeatures::forInstallation($installation);
        $this->assertCount(2, $effective);

        $dashboard = collect($effective)->firstWhere('key', 'dashboard');
        $reports = collect($effective)->firstWhere('key', 'advanced_reports');

        $this->assertTrue($dashboard['enabled']);
        $this->assertFalse($dashboard['overridden']);
        $this->assertFalse($reports['enabled']);
        $this->assertFalse($reports['overridden']);

        // لقطة التوقيع: الممكنة فقط
        $license = License::factory()->active()->create(['installation_id' => $installation->id]);
        $this->assertSame(['dashboard'], $license->features);
    }

    #[Test]
    public function manager_sets_and_clears_override_via_http(): void
    {
        $manager = $this->userWithRole('operations_manager');
        [$installation, $alwaysOn, $alwaysOff] = $this->installationWithFeatures();

        // تجاوز: تفعيل ميزة معطلة افتراضيًا
        $this->asUser($manager)
            ->post(route('installations.features.override', $installation), [
                'product_feature_id' => $alwaysOff->id,
                'enabled' => '1',
            ])
            ->assertRedirect();

        $override = InstallationFeature::query()
            ->where('installation_id', $installation->id)
            ->where('product_feature_id', $alwaysOff->id)
            ->firstOrFail();
        $this->assertTrue($override->is_enabled);
        $this->assertSame('override', $override->source);
        $this->assertSame($manager->id, $override->updated_by);

        // الافتراضية المفعلة تحصل على تجاوز تعطيل
        $this->asUser($manager)
            ->post(route('installations.features.override', $installation), [
                'product_feature_id' => $alwaysOn->id,
                'enabled' => '0',
            ])
            ->assertRedirect();

        $effective = collect(EffectiveFeatures::forInstallation($installation));
        $this->assertTrue($effective->firstWhere('key', 'advanced_reports')['enabled']);
        $this->assertFalse($effective->firstWhere('key', 'dashboard')['enabled']);

        // Audit لكل تجاوز
        $audits = AuditLog::query()->where('action', 'features.override_set')->count();
        $this->assertSame(2, $audits);

        // لقطة الترخيص القادم تعكس التجاوزات
        $license = License::factory()->active()->create(['installation_id' => $installation->id]);
        $this->assertSame(['advanced_reports'], $license->fresh()->features);

        // مسح التجاوز يعيد الافتراضي
        $this->asUser($manager)
            ->post(route('installations.features.clear', $installation), [
                'product_feature_id' => $alwaysOn->id,
            ])
            ->assertRedirect();

        $this->assertNull(InstallationFeature::query()
            ->where('installation_id', $installation->id)
            ->where('product_feature_id', $alwaysOn->id)
            ->first());

        $effective = collect(EffectiveFeatures::forInstallation($installation));
        $this->assertTrue($effective->firstWhere('key', 'dashboard')['enabled']);
        $this->assertFalse($effective->firstWhere('key', 'dashboard')['overridden']);
    }

    #[Test]
    public function override_for_feature_of_another_product_is_rejected(): void
    {
        $manager = $this->userWithRole('operations_manager');
        [$installation] = $this->installationWithFeatures();

        $foreignFeature = ProductFeature::factory()->create([
            'key' => 'foreign_feature',
        ]); // منتج آخر

        $this->asUser($manager)
            ->post(route('installations.features.override', $installation), [
                'product_feature_id' => $foreignFeature->id,
                'enabled' => '1',
            ])
            ->assertSessionHasErrors('feature');

        $this->assertSame(0, InstallationFeature::query()->count());
    }

    #[Test]
    public function override_requires_permission(): void
    {
        $agent = $this->userWithRole('support_agent');
        [$installation, $alwaysOn] = $this->installationWithFeatures();

        $this->asUser($agent)
            ->post(route('installations.features.override', $installation), [
                'product_feature_id' => $alwaysOn->id,
                'enabled' => '0',
            ])
            ->assertForbidden();

        $this->assertSame(0, InstallationFeature::query()->count());
    }

    #[Test]
    public function setting_page_lists_effective_features(): void
    {
        $manager = $this->userWithRole('operations_manager');
        [$installation] = $this->installationWithFeatures();

        $this->followingRedirects()->asUser($manager)
            ->get(route('installations.show', $installation))
            ->assertOk()
            ->assertSee('dashboard')
            ->assertSee(__('licensing.effective_features'));
    }
}
