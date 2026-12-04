<?php

namespace Tests\Feature\Releases;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Products\Models\Product;
use App\Modules\Releases\Models\Release;
use App\Modules\Updates\Models\UpdateApproval;
use Database\Factories\UserFactory;
use Tests\TestCase;

/**
 * إدارة الإصدارات — M9 (خطة التنفيذ §8-M9؛ §4.13): التسجيل، الربط بالمكونات،
 * النشر، السحب، checksum إذا توزعت ملفات، التفرد، والصلاحيات الخادمية.
 */
final class ReleaseManagementTest extends TestCase
{
    private User $operationsManager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operationsManager = $this->userWithRole('operations_manager', 'ops@test.local');
    }

    private function payload(array $overrides = []): array
    {
        /** @var Release $release */
        $release = Release::factory()->make();

        return array_merge([
            'product_id' => $release->product_id,
            'component_id' => $release->component_id,
            'version' => '1.2.0',
            'channel' => 'stable',
            'notes' => 'إصلاح مشكلة اتصال',
            'is_mandatory' => false,
            'mandatory_after' => null,
            'download_url' => null,
            'checksum_sha256' => null,
        ], $overrides);
    }

    // ─── التسجيل والتحقق الخادمي ─────────────────────────────────────────────

    public function test_operations_manager_registers_release_as_draft(): void
    {
        $data = $this->payload();

        $response = $this->asUser($this->operationsManager)
            ->post(route('releases.store'), $data);

        $release = Release::query()->sole();

        $response->assertRedirect(route('releases.show', $release));
        $this->assertSame(Release::STATUS_DRAFT, $release->status);
        $this->assertNull($release->released_at);
        $this->assertSame($this->operationsManager->id, $release->created_by);

        $this->assertSame(1, AuditLog::query()->where('action', 'releases.created')->count());
    }

    public function test_invalid_semver_version_is_rejected(): void
    {
        $this->asUser($this->operationsManager)
            ->post(route('releases.store'), $this->payload(['version' => 'v1.2.3']))
            ->assertSessionHasErrors('version');

        $this->asUser($this->operationsManager)
            ->post(route('releases.store'), $this->payload(['version' => '1.2']))
            ->assertSessionHasErrors('version');

        $this->assertSame(0, Release::query()->count());
    }

    public function test_duplicate_version_for_same_component_is_rejected(): void
    {
        /** @var Release $existing */
        $existing = Release::factory()->released()->create(['version' => '1.2.0']);

        $this->asUser($this->operationsManager)
            ->post(route('releases.store'), $this->payload([
                'product_id' => $existing->product_id,
                'component_id' => $existing->component_id,
                'version' => '1.2.0',
            ]))
            ->assertSessionHasErrors('version');

        $this->assertSame(1, Release::query()->count());
    }

    public function test_checksum_is_required_with_download_url(): void
    {
        $this->asUser($this->operationsManager)
            ->post(route('releases.store'), $this->payload(['download_url' => 'https://cdn.example.com/app-1.2.0.zip']))
            ->assertSessionHasErrors('checksum_sha256');

        // بصمة غير سداسية ترفض
        $this->asUser($this->operationsManager)
            ->post(route('releases.store'), $this->payload([
                'download_url' => 'https://cdn.example.com/app-1.2.0.zip',
                'checksum_sha256' => 'zzzz-not-hex',
            ]))
            ->assertSessionHasErrors('checksum_sha256');

        $this->assertSame(0, Release::query()->count());

        // بصمة صحيحة 64 hex تقبل
        $this->asUser($this->operationsManager)
            ->post(route('releases.store'), $this->payload([
                'download_url' => 'https://cdn.example.com/app-1.2.0.zip',
                'checksum_sha256' => str_repeat('ab', 32),
            ]))
            ->assertRedirect();

        $release = Release::query()->sole();
        $this->assertSame(str_repeat('ab', 32), $release->checksum_sha256);
    }

    public function test_release_component_must_belong_to_product_and_be_active(): void
    {
        /** @var Release $release */
        $release = Release::factory()->make();

        // مكون من منتج آخر
        /** @var Release $other */
        $other = Release::factory()->make();

        $this->asUser($this->operationsManager)
            ->post(route('releases.store'), $this->payload([
                'product_id' => $release->product_id,
                'component_id' => $other->component_id,
            ]))
            ->assertSessionHasErrors('component_id');

        // منتج غير نشط
        $draftProduct = Product::factory()->draft()->create();

        $this->asUser($this->operationsManager)
            ->post(route('releases.store'), $this->payload(['product_id' => $draftProduct->id]))
            ->assertSessionHasErrors('product_id');
    }

    public function test_mandatory_after_requires_mandatory_flag(): void
    {
        $this->asUser($this->operationsManager)
            ->post(route('releases.store'), $this->payload([
                'is_mandatory' => false,
                'mandatory_after' => now()->addDays(7)->format('Y-m-d H:i:s'),
            ]))
            ->assertSessionHasErrors('mandatory_after');
    }

    // ─── النشر والسحب — آلة الحالة عبر Actions ───────────────────────────────

    public function test_publish_sets_released_at_and_enables_availability(): void
    {
        /** @var Release $release */
        $release = Release::factory()->create(['version' => '2.0.0']);

        $this->asUser($this->operationsManager)
            ->post(route('releases.publish', $release))
            ->assertRedirect(route('releases.show', $release));

        $release->refresh();
        $this->assertSame(Release::STATUS_RELEASED, $release->status);
        $this->assertNotNull($release->released_at);

        $this->assertSame(1, AuditLog::query()
            ->where('action', 'releases.status_changed')
            ->where('entity_id', (string) $release->id)
            ->count());
    }

    public function test_publish_rejected_for_released_and_withdrawn(): void
    {
        $released = Release::factory()->released()->create();
        $withdrawn = Release::factory()->withdrawn()->create();

        $this->asUser($this->operationsManager)->post(route('releases.publish', $released))
            ->assertSessionHasErrors('status');

        $this->asUser($this->operationsManager)->post(route('releases.publish', $withdrawn))
            ->assertSessionHasErrors('status');
    }

    public function test_withdraw_requires_reason_and_cancels_pending_approvals(): void
    {
        /** @var Release $release */
        $release = Release::factory()->released()->create();

        $approval = UpdateApproval::factory()->create([
            'release_id' => $release->id,
        ]);

        // بلا سبب يرفض
        $this->asUser($this->operationsManager)
            ->post(route('releases.withdraw', $release), ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->asUser($this->operationsManager)
            ->post(route('releases.withdraw', $release), ['reason' => 'ثغرة حرجة في هذا الإصدار — سحب فوري'])
            ->assertRedirect(route('releases.show', $release));

        $release->refresh();
        $this->assertSame(Release::STATUS_WITHDRAWN, $release->status);
        $this->assertSame(UpdateApproval::STATUS_CANCELLED, $approval->fresh()->status);

        $this->assertSame(1, AuditLog::query()->where('action', 'releases.status_changed')->count());
    }

    public function test_released_version_is_immutable_but_mandatory_fields_editable(): void
    {
        /** @var Release $release */
        $release = Release::factory()->released()->create(['version' => '1.5.0']);

        // تغيير الإصدار على منشور يرفض خادمياً (لا يمر عبر الحقول المسموحة)
        $this->asUser($this->operationsManager)
            ->put(route('releases.update', $release), ['version' => '9.9.9'])
            ->assertRedirect(route('releases.show', $release));

        $this->assertSame('1.5.0', $release->fresh()->version);

        // الإلزامية والملاحظات تتعدل على المنشور
        $this->asUser($this->operationsManager)
            ->put(route('releases.update', $release), [
                'is_mandatory' => '1',
                'mandatory_after' => now()->addWeek()->format('Y-m-d H:i:s'),
                'notes' => 'إلزامية بسبب ثغرة أمنية',
            ])
            ->assertRedirect(route('releases.show', $release));

        $release->refresh();
        $this->assertTrue($release->is_mandatory);
        $this->assertNotNull($release->mandatory_after);
    }

    public function test_draft_version_edit_updates_record(): void
    {
        /** @var Release $release */
        $release = Release::factory()->create(['version' => '1.0.0']);

        $this->asUser($this->operationsManager)
            ->put(route('releases.update', $release), ['version' => '1.0.1'])
            ->assertRedirect(route('releases.show', $release));

        $this->assertSame('1.0.1', $release->fresh()->version);
    }

    // ─── الوصول والعرض ──────────────────────────────────────────────────────

    public function test_index_and_show_are_viewable_with_permission(): void
    {
        /** @var Release $release */
        $release = Release::factory()->released()->create();

        $this->asUser($this->operationsManager)->get(route('releases.index'))->assertOk();
        $this->asUser($this->operationsManager)->get(route('releases.show', $release))->assertOk();
    }

    public function test_user_without_permission_is_denied_on_all_release_routes(): void
    {
        $plain = UserFactory::new()->withPassword('secret-password-1')->create();
        /** @var Release $release */
        $release = Release::factory()->released()->create();

        $this->asUser($plain)->get(route('releases.index'))->assertForbidden();
        $this->asUser($plain)->get(route('releases.create'))->assertForbidden();
        $this->asUser($plain)->post(route('releases.store'), $this->payload())->assertForbidden();
        $this->asUser($plain)->post(route('releases.publish', $release))->assertForbidden();

        // لا إصدار جديد أُنشئ — الوحيد هو الذي أُنشئ أعلاه لفحص النشر ولم يُمس
        $this->assertSame(1, Release::query()->count());
        $this->assertSame(Release::STATUS_RELEASED, $release->fresh()->status);
    }

    public function test_support_agent_and_auditor_have_read_only_access(): void
    {
        $agent = $this->userWithRole('support_agent', 'agent@test.local');
        $auditor = $this->userWithRole('auditor', 'audit@test.local');
        /** @var Release $release */
        $release = Release::factory()->released()->create();

        foreach ([$agent, $auditor] as $user) {
            $this->asUser($user)->get(route('releases.index'))->assertOk();
            $this->asUser($user)->get(route('releases.show', $release))->assertOk();
            $this->asUser($user)->post(route('releases.store'), $this->payload())->assertForbidden();
            $this->asUser($user)->post(route('releases.publish', $release))->assertForbidden();
        }
    }
}
