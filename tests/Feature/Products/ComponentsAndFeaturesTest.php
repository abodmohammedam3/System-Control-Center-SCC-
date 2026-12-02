<?php

namespace Tests\Feature\Products;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\ProductComponent;
use App\Modules\Products\Models\ProductFeature;
use Illuminate\Database\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M2: مكونات متعددة الأنواع وميزات بمفتاح فريد داخل المنتج، مع تدقيق وحماية IDOR.
 * معيار القبول: مكونات متعددة الأنواع وميزات لكل منتج (خطة التنفيذ §8-M2).
 */
final class ComponentsAndFeaturesTest extends TestCase
{
    #[Test]
    public function product_can_have_components_of_multiple_types(): void
    {
        $admin = $this->confirmedAdmin();
        $product = Product::factory()->create();

        foreach (ProductComponent::TYPES as $type) {
            $this->asUser($admin)->post(route('products.components.store', $product), [
                'name' => 'مكون '.$type,
                'type' => $type,
            ])->assertRedirect();
        }

        $this->assertSame(6, $product->components()->count());
        $this->assertSame(ProductComponent::TYPES, $product->components()->orderBy('id')->pluck('type')->all());
    }

    #[Test]
    public function invalid_component_type_is_rejected(): void
    {
        $admin = $this->confirmedAdmin();
        $product = Product::factory()->create();

        $this->asUser($admin)->post(route('products.components.store', $product), [
            'name' => 'مكون زائف',
            'type' => 'mainframe',
        ])->assertSessionHasErrors('type');

        $this->assertSame(0, $product->components()->count());
    }

    #[Test]
    public function component_starts_as_draft_and_transitions_via_state_machine(): void
    {
        $admin = $this->confirmedAdmin();
        $product = Product::factory()->create();

        $this->asUser($admin)->post(route('products.components.store', $product), [
            'name' => 'واجهة الويب',
            'type' => 'web',
            'is_required' => '1',
        ])->assertRedirect();

        $component = $product->components()->first();
        $this->assertSame('draft', $component->status);
        $this->assertTrue($component->is_required);

        // draft → active
        $this->asUser($admin)->patch(route('products.components.status', [$product, $component]), [
            'status' => 'active',
            'reason' => 'اعتماد المكون بعد الاختبار',
        ])->assertRedirect();

        $component->refresh();
        $this->assertSame('active', $component->status);

        // active → draft مرفوض
        $this->asUser($admin)->patch(route('products.components.status', [$product, $component]), [
            'status' => 'draft',
            'reason' => 'محاولة تراجع غير مسجلة',
        ])->assertSessionHasErrors('status');

        $component->refresh();
        $this->assertSame('active', $component->status);

        $audit = AuditLog::query()->where('action', 'products.components.status_rejected')->latest('id')->first();
        $this->assertNotNull($audit);
    }

    #[Test]
    public function component_of_another_product_is_not_accessible(): void
    {
        $admin = $this->confirmedAdmin();
        $productA = Product::factory()->create();
        $productB = Product::factory()->create();
        $componentOfB = ProductComponent::factory()->create(['product_id' => $productB->id]);

        $this->asUser($admin)->put(route('products.components.update', [$productA, $componentOfB]), [
            'name' => 'اختراق',
            'type' => 'web',
        ])->assertNotFound();

        $this->asUser($admin)->patch(route('products.components.status', [$productA, $componentOfB]), [
            'status' => 'active',
            'reason' => 'محاولة تفعيل عبر مسار خاطئ',
        ])->assertNotFound();

        $componentOfB->refresh();
        $this->assertSame('active', $componentOfB->status); // القيمة الافتراضية من المصنع لم تتغير
    }

    #[Test]
    public function feature_key_is_unique_within_product_but_reusable_across_products(): void
    {
        $admin = $this->confirmedAdmin();
        $productA = Product::factory()->create();
        $productB = Product::factory()->create();

        $this->asUser($admin)->post(route('products.features.store', $productA), [
            'key' => 'multi_branch',
            'name' => 'الفروع المتعددة',
        ])->assertRedirect();

        // نفس المفتاح داخل نفس المنتج — مرفوض
        $this->asUser($admin)->post(route('products.features.store', $productA), [
            'key' => 'multi_branch',
            'name' => 'محاولة تكرار',
        ])->assertSessionHasErrors('key');

        // نفس المفتاح في منتج آخر — مسموح
        $this->asUser($admin)->post(route('products.features.store', $productB), [
            'key' => 'multi_branch',
            'name' => 'الفروع المتعددة',
        ])->assertRedirect();

        $this->assertSame(1, $productA->features()->where('key', 'multi_branch')->count());
        $this->assertSame(1, $productB->features()->where('key', 'multi_branch')->count());

        // تحقق الفهرس المركب في قاعدة البيانات نفسها
        $this->expectException(UniqueConstraintViolationException::class);
        ProductFeature::query()->create([
            'product_id' => $productA->id,
            'key' => 'multi_branch',
            'name' => 'تجاوز مباشر',
        ]);
    }

    #[Test]
    public function feature_key_format_is_enforced(): void
    {
        $admin = $this->confirmedAdmin();
        $product = Product::factory()->create();

        $this->asUser($admin)->post(route('products.features.store', $product), [
            'key' => 'Invalid Key!',
            'name' => 'مفتاح خاطئ',
        ])->assertSessionHasErrors('key');

        $this->assertSame(0, $product->features()->count());
    }

    #[Test]
    public function feature_key_is_immutable_after_creation(): void
    {
        $admin = $this->confirmedAdmin();
        $feature = ProductFeature::factory()->create(['key' => 'audit_log']);

        $this->asUser($admin)->put(route('products.features.update', [$feature->product, $feature]), [
            'key' => 'audit_log_v2',
            'name' => $feature->name,
        ])->assertSessionHasErrors('key');

        $feature->refresh();
        $this->assertSame('audit_log', $feature->key);
    }

    #[Test]
    public function feature_can_be_updated_with_audit(): void
    {
        $admin = $this->confirmedAdmin();
        $feature = ProductFeature::factory()->create(['name' => 'الاسم الأصلي', 'default_enabled' => false]);

        $this->asUser($admin)->put(route('products.features.update', [$feature->product, $feature]), [
            'name' => 'الاسم الجديد',
            'default_enabled' => '1',
        ])->assertRedirect();

        $feature->refresh();
        $this->assertSame('الاسم الجديد', $feature->name);
        $this->assertTrue($feature->default_enabled);

        $audit = AuditLog::query()->where('action', 'products.features.updated')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('الاسم الأصلي', $audit->old_values['name']);
    }

    #[Test]
    public function feature_of_another_product_is_not_accessible(): void
    {
        $admin = $this->confirmedAdmin();
        $productA = Product::factory()->create();
        $productB = Product::factory()->create();
        $featureOfB = ProductFeature::factory()->create(['product_id' => $productB->id]);

        $this->asUser($admin)->put(route('products.features.update', [$productA, $featureOfB]), [
            'name' => 'اختراق',
        ])->assertNotFound();

        $featureOfB->refresh();
        $this->assertNotSame('اختراق', $featureOfB->name);
    }
}
