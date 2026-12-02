<?php

namespace Tests\Feature\Products;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Products\Models\Product;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * متطلبات M2: إدارة المنتجات — إنشاء كمسودة، كود فريد، تعديل، وانتقالات حالة وفق §7.
 * draft → active/retired، active → retired، retired نهائي.
 */
final class ProductManagementTest extends TestCase
{
    #[Test]
    public function admin_can_create_product_and_it_starts_as_draft(): void
    {
        $admin = $this->confirmedAdmin();

        $this->asUser($admin)->post(route('products.store'), [
            'code' => 'sys_qat',
            'name' => 'نظام القاطع',
            'description' => 'نظام إدارة مخصص للعملاء',
            'current_version' => '1.0.0',
        ])->assertRedirect();

        $product = Product::query()->where('code', 'SYS_QAT')->first();
        $this->assertNotNull($product);
        $this->assertSame('draft', $product->status);

        $audit = AuditLog::query()->where('action', 'products.created')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame((string) $product->id, $audit->entity_id);
    }

    #[Test]
    public function product_code_must_be_unique(): void
    {
        $admin = $this->confirmedAdmin();
        Product::factory()->create(['code' => 'SYS_QAT']);

        $this->asUser($admin)->post(route('products.store'), [
            'code' => 'SYS_QAT',
            'name' => 'منتج مكرر',
        ])->assertSessionHasErrors('code');

        $this->assertSame(1, Product::query()->where('code', 'SYS_QAT')->count());
    }

    #[Test]
    public function invalid_code_format_is_rejected(): void
    {
        $admin = $this->confirmedAdmin();

        $this->asUser($admin)->post(route('products.store'), [
            'code' => 'كود عربي مع مسافة!',
            'name' => 'منتج بكود خاطئ',
        ])->assertSessionHasErrors('code');

        $this->assertSame(0, Product::query()->count());
    }

    #[Test]
    public function product_can_be_updated_and_audit_records_changes(): void
    {
        $admin = $this->confirmedAdmin();
        $product = Product::factory()->create(['name' => 'الاسم الأصلي']);

        $this->asUser($admin)->put(route('products.update', $product), [
            'code' => $product->code,
            'name' => 'الاسم المعدل',
            'current_version' => '2.0.0',
        ])->assertRedirect();

        $product->refresh();
        $this->assertSame('الاسم المعدل', $product->name);
        $this->assertSame('2.0.0', $product->current_version);

        $audit = AuditLog::query()->where('action', 'products.updated')->latest('id')->first();
        $this->assertSame('الاسم الأصلي', $audit->old_values['name']);
        $this->assertSame('الاسم المعدل', $audit->new_values['name']);
    }

    #[Test]
    public function product_status_transitions_follow_the_state_machine(): void
    {
        $admin = $this->confirmedAdmin();
        $product = Product::factory()->draft()->create();

        // draft → active
        $this->asUser($admin)->patch(route('products.status', $product), [
            'status' => 'active',
            'reason' => 'اعتماد المنتج للبيع',
        ])->assertRedirect();

        $product->refresh();
        $this->assertSame('active', $product->status);

        // active → retired
        $this->asUser($admin)->patch(route('products.status', $product), [
            'status' => 'retired',
            'reason' => 'انتهاء دورة حياة المنتج',
        ])->assertRedirect();

        $product->refresh();
        $this->assertSame('retired', $product->status);

        $audit = AuditLog::query()->where('action', 'products.status_changed')->orderByDesc('id')->first();
        $this->assertSame('active', $audit->old_values['status']);
        $this->assertSame('retired', $audit->new_values['status']);
    }

    #[Test]
    public function retired_product_is_terminal(): void
    {
        $admin = $this->confirmedAdmin();
        $product = Product::factory()->retired()->create();

        $this->asUser($admin)->patch(route('products.status', $product), [
            'status' => 'active',
            'reason' => 'محاولة إحياء منتج متقاعد',
        ])->assertSessionHasErrors('status');

        $product->refresh();
        $this->assertSame('retired', $product->status);

        $audit = AuditLog::query()->where('action', 'products.status_rejected')->latest('id')->first();
        $this->assertNotNull($audit);
    }

    #[Test]
    public function code_of_active_product_cannot_be_changed(): void
    {
        $admin = $this->confirmedAdmin();
        $product = Product::factory()->create(['code' => 'SYS_QAT', 'status' => 'active']);

        $this->asUser($admin)->put(route('products.update', $product), [
            'code' => 'SYS_NEW',
            'name' => $product->name,
        ])->assertRedirect();

        $product->refresh();
        $this->assertSame('SYS_QAT', $product->code);
    }

    #[Test]
    public function code_of_draft_product_can_be_changed(): void
    {
        $admin = $this->confirmedAdmin();
        $product = Product::factory()->draft()->create(['code' => 'OLD_CODE']);

        $this->asUser($admin)->put(route('products.update', $product), [
            'code' => 'NEW_CODE',
            'name' => $product->name,
        ])->assertRedirect();

        $product->refresh();
        $this->assertSame('NEW_CODE', $product->code);
    }

    #[Test]
    public function products_have_no_delete_route(): void
    {
        $admin = $this->confirmedAdmin();
        $product = Product::factory()->create();

        // المسار موجود بطرق أخرى → 405 Method Not Allowed يثبت عدم وجود DELETE
        $this->asUser($admin)->delete('/products/'.$product->id)->assertStatus(405);
    }
}
