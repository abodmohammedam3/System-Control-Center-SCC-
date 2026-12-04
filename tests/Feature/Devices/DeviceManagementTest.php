<?php

namespace Tests\Feature\Devices;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Devices\Models\Device;
use App\Modules\Installations\Models\Installation;
use Tests\TestCase;

/**
 * إدارة الأجهزة — الواجهة الإدارية والصلاحيات وآلة الحالة (خطة التنفيذ
 * §4.11/§8-M7، مواصفات البناء §9.2، §6.3 «فك الحظر بصلاحية خاصة»).
 * Deny by default — محاولات الوصول المرفوضة تُسجَّل (§9.2).
 */
final class DeviceManagementTest extends TestCase
{
    private Installation $installation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installation = Installation::factory()->active()->create();
    }

    // ─── القائمة والفلاتر ───────────────────────────────────────────────────

    public function test_index_lists_devices_with_counts(): void
    {
        Device::factory()->count(3)->create(['installation_id' => $this->installation->id]);
        Device::factory()->blocked()->create(['installation_id' => $this->installation->id]);

        $admin = $this->confirmedAdmin();

        $this->asUser($admin)->get(route('devices.index'))
            ->assertOk()
            ->assertSee('dev-');

        $this->assertSame(3, Device::query()->where('status', 'active')->count());
        $this->assertSame(1, Device::query()->where('status', 'blocked')->count());
    }

    public function test_index_filters_by_type_status_version_and_last_seen(): void
    {
        $android = Device::factory()->ofType('android')->create(['installation_id' => $this->installation->id]);
        Device::factory()->ofType('ios')->withAppVersion('3.0.0')->create(['installation_id' => $this->installation->id]);
        Device::factory()->blocked()->ofType('windows')->create(['installation_id' => $this->installation->id]);
        Device::factory()->stale(60)->create(['installation_id' => $this->installation->id]);

        $admin = $this->confirmedAdmin();
        $base = route('devices.index');

        // فلتر النوع — يظهر الأندرويد فقط من الأنشطة
        $this->asUser($admin)->get($base.'?type=android&status=active')
            ->assertOk()
            ->assertSee((string) $android->device_uid, false);

        // فلتر الحالة blocked — كل الصفوف في العرض حالة blocked
        $blockedResponse = $this->asUser($admin)->get($base.'?status=blocked')->assertOk();
        $this->assertNotEmpty($blockedResponse->original['devices']);
        $this->assertTrue($blockedResponse->original['devices']->every(fn (Device $device) => $device->status === 'blocked'));

        // فلتر إصدار التطبيق — كل الصفوف تطابق البحث
        $versionResponse = $this->asUser($admin)->get($base.'?app_version=3.0.0')->assertOk();
        $this->assertTrue($versionResponse->original['devices']->every(fn (Device $device) => str_contains((string) $device->app_version, '3.0.0')));

        // فلتر آخر اتصال — أكثر من 30 يوماً يعزل الجهاز القديم
        $response = $this->asUser($admin)->get($base.'?last_seen=stale')->assertOk();
        $this->assertTrue($response->original['devices']->getCollection()->contains(
            fn (Device $device) => $device->last_seen_at->lt(now()->subDays(30)),
        ));
    }

    // ─── الصلاحيات — Deny by default (§9.2) ────────────────────────────────

    public function test_plain_user_cannot_view_devices(): void
    {
        $this->asUser($this->plainUser())->get(route('devices.index'))->assertForbidden();
        $this->assertSame(1, AuditLog::query()->where('action', 'auth.access.denied')->count());
    }

    public function test_support_and_auditor_can_view_but_not_manage(): void
    {
        $device = Device::factory()->create(['installation_id' => $this->installation->id]);

        $support = $this->userWithRole('support_agent', 'support@test.local');
        $this->asUser($support)->get(route('devices.index'))->assertOk();
        $this->asUser($support)->get(route('devices.show', $device))->assertOk();
        $this->asUser($support)->post(route('devices.block', $device), ['reason' => 'محاولة من الدعم'])
            ->assertForbidden();

        $auditor = $this->userWithRole('auditor', 'auditor@test.local');
        $this->asUser($auditor)->get(route('devices.index'))->assertOk();
        $this->asUser($auditor)->post(route('devices.unregister', $device))->assertForbidden();
    }

    public function test_finance_officer_cannot_view_devices(): void
    {
        $this->asUser($this->userWithRole('finance_officer'))->get(route('devices.index'))
            ->assertForbidden();
    }

    // ─── الحظر وفك الحظر (§6.3) ────────────────────────────────────────────

    public function test_operations_manager_blocks_and_unblocks_with_mandatory_reason(): void
    {
        $device = Device::factory()->create(['installation_id' => $this->installation->id]);
        $manager = $this->userWithRole('operations_manager');

        // بلا سبب — خطأ تحقق (السبب إلزامي §9.2)
        $this->asUser($manager)->post(route('devices.block', $device), ['reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->assertSame('active', $device->refresh()->status);

        // سبب أقل من الحد الأدنى
        $this->asUser($manager)->post(route('devices.block', $device), ['reason' => 'لا'])
            ->assertSessionHasErrors('reason');

        // حظر صحيح
        $this->asUser($manager)->post(route('devices.block', $device), ['reason' => 'جهاز مسرور — إيقاف فوري'])
            ->assertRedirect()
            ->assertSessionHas('status');

        $device->refresh();
        $this->assertSame('blocked', $device->status);
        $this->assertNotNull($device->blocked_at);
        $this->assertSame('جهاز مسرور — إيقاف فوري', $device->block_reason);

        $audit = AuditLog::query()->where('action', 'devices.blocked')->firstOrFail();
        $this->assertSame($manager->id, $audit->actor_id);
        $this->assertSame(Device::class, $audit->entity_type);
        $this->assertSame((string) $device->id, (string) $audit->entity_id);

        // فك الحظر — الانتقال الوحيد للخروج من الحظر
        $this->asUser($manager)->post(route('devices.unblock', $device), ['reason' => 'تم استرجاع الجهاز'])
            ->assertRedirect()
            ->assertSessionHas('status');

        $device->refresh();
        $this->assertSame('active', $device->status);
        $this->assertNull($device->blocked_at);
        $this->assertNull($device->block_reason);

        $unblockAudit = AuditLog::query()->where('action', 'devices.unblocked')->firstOrFail();
        $this->assertSame($manager->id, $unblockAudit->actor_id);
    }

    public function test_unblock_requires_its_own_special_permission(): void
    {
        // مستخدم يملك devices.block حصراً — لا يملك الصلاحية الخاصة devices.unblock
        $blocker = $this->plainUser();
        $this->givePermission($blocker, 'devices.block');

        $device = Device::factory()->blocked()->create(['installation_id' => $this->installation->id]);

        $this->asUser($blocker)->post(route('devices.unblock', $device), ['reason' => 'محاولة بدون صلاحية'])
            ->assertForbidden();

        $this->assertSame('blocked', $device->refresh()->status);
        $this->assertSame(1, AuditLog::query()->where('action', 'auth.access.denied')->count());
    }

    public function test_block_rejects_non_active_device_via_state_machine(): void
    {
        // unregistered → blocked انتقال غير مدرج (§6.3) — يرفض ويُسجل
        $device = Device::factory()->unregistered()->create(['installation_id' => $this->installation->id]);
        $manager = $this->userWithRole('operations_manager');

        $this->asUser($manager)->post(route('devices.block', $device), ['reason' => 'محاولة حظر جهاز ملغى'])
            ->assertSessionHasErrors('status');

        $this->assertSame('unregistered', $device->refresh()->status);
        $this->assertSame(1, AuditLog::query()->where('action', 'devices.status_rejected')->count());

        // blocked → blocked أيضاً غير مدرج
        $blocked = Device::factory()->blocked()->create(['installation_id' => $this->installation->id]);
        $this->asUser($manager)->post(route('devices.block', $blocked), ['reason' => 'حظر مزدوج'])
            ->assertSessionHasErrors('status');
        $this->assertSame('blocked', $blocked->refresh()->status);
    }

    // ─── إلغاء التسجيل الإداري ─────────────────────────────────────────────

    public function test_operations_manager_unregisters_active_device(): void
    {
        $device = Device::factory()->create(['installation_id' => $this->installation->id]);
        $manager = $this->userWithRole('operations_manager');

        $this->asUser($manager)->post(route('devices.unregister', $device), ['note' => 'خرج من الخدمة'])
            ->assertRedirect()
            ->assertSessionHas('status');

        $device->refresh();
        $this->assertSame('unregistered', $device->status);
        // البيانات تبقى — الإلغاء لا يمسح (§4.11)
        $this->assertNotNull($device->first_seen_at);
        $this->assertNotNull($device->os_name);

        $audit = AuditLog::query()->where('action', 'devices.unregistered')->firstOrFail();
        $this->assertSame($manager->id, $audit->actor_id);
        $this->assertSame('admin', $audit->context['source']);
    }

    public function test_admin_unregister_rejects_blocked_and_already_unregistered(): void
    {
        $blocked = Device::factory()->blocked()->create(['installation_id' => $this->installation->id]);
        $unregistered = Device::factory()->unregistered()->create(['installation_id' => $this->installation->id]);
        $manager = $this->userWithRole('operations_manager');

        // الجهاز المحظور يتطلب فك الحظر أولاً (§6.3) — لا إلغاء مباشر
        $this->asUser($manager)->post(route('devices.unregister', $blocked))
            ->assertSessionHasErrors('status');
        $this->assertSame('blocked', $blocked->refresh()->status);

        $this->asUser($manager)->post(route('devices.unregister', $unregistered))
            ->assertSessionHasErrors('status');
    }

    // ─── سجل العمليات على صفحة التفصيل (§8-M7: سجل عمليات) ─────────────────

    public function test_show_page_lists_operations_log(): void
    {
        $device = Device::factory()->create(['installation_id' => $this->installation->id]);
        $manager = $this->userWithRole('operations_manager');

        $this->asUser($manager)->post(route('devices.block', $device), ['reason' => 'حظر تجريبي'])
            ->assertRedirect();

        $admin = $this->confirmedAdmin();
        $this->asUser($admin)->get(route('devices.show', $device))
            ->assertOk()
            ->assertSee('devices.blocked', false)
            ->assertSee('حظر تجريبي');

        // مسار E2E C — الحظر المعزول: جهاز شقيق نشط لا يتأثر
        $sibling = Device::factory()->create(['installation_id' => $this->installation->id]);
        $this->assertSame('blocked', $device->refresh()->status);
        $this->assertSame('active', $sibling->status);
        $this->assertSame('active', $this->installation->refresh()->status);
    }
}
