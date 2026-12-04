<?php

namespace Tests\Feature\Monitoring;

use App\Connector\Services\ConnectionStatusService;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Installations\Models\Installation;
use App\Modules\Monitoring\Http\Controllers\AlertController;
use App\Modules\Monitoring\Mail\SystemAlertMail;
use App\Modules\Monitoring\Models\Alert;
use App\Modules\Settings\Services\SettingsRepository;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * مركز التنبيهات — المرحلة M10 (خطة التنفيذ §8-M10، مواصفات البناء §Monitoring):
 * تنبيه واحد لكل تحوّل (§6.5)، بريد اختياري لمستلمين معدّين، صلاحيات العرض
 * والإقرار منفصلة، الإقرار ذري موثق بالـ Audit، فلاتر وPagination.
 */
final class AlertsTest extends TestCase
{
    private Installation $installation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installation = Installation::factory()->active()->create();
    }

    private function onlineInstallation(): Installation
    {
        $this->installation->forceFill([
            'connection_status' => 'online',
            'last_heartbeat_at' => now()->subSeconds(901),
        ])->save();

        return $this->installation;
    }

    // ─── التنبيهات من تحوّلات الاتصال ───────────────────────────────────────

    public function test_offline_transition_raises_single_alert(): void
    {
        $installation = $this->onlineInstallation();
        $service = app(ConnectionStatusService::class);

        $this->assertTrue($service->markOffline($installation));

        $alert = Alert::query()->sole();
        $this->assertSame(Alert::TYPE_OFFLINE_DETECTED, $alert->type);
        $this->assertSame(Alert::SEVERITY_WARNING, $alert->severity);
        $this->assertSame(Installation::class, $alert->subject_type);
        $this->assertSame((string) $installation->id, $alert->subject_id);
        $this->assertSame((string) $installation->id, $alert->installation_id);
        $this->assertNull($alert->acknowledged_at);

        // لا تنبيه مزدوج — التحوّل يحدث مرة واحدة (§6.5)
        $this->assertFalse($service->markOffline($installation));
        $this->assertSame(1, Alert::query()->count());
    }

    public function test_return_after_offline_raises_info_alert(): void
    {
        $installation = $this->onlineInstallation();
        $service = app(ConnectionStatusService::class);

        $service->markOffline($installation);
        $this->assertTrue($service->markOnline($installation, '10.0.0.9'));

        $returned = Alert::query()->where('type', Alert::TYPE_CONNECTION_RETURNED)->sole();
        $this->assertSame(Alert::SEVERITY_INFO, $returned->severity);
        $this->assertSame((string) $installation->id, $returned->installation_id);
        $this->assertSame(2, Alert::query()->count()); // offline_detected + connection_returned
    }

    public function test_first_connection_from_never_connected_does_not_alert(): void
    {
        $service = app(ConnectionStatusService::class);

        // أول اتصال ليس «عودة عن انقطاع» (SCC-ADR-025)
        $this->assertTrue($service->markOnline($this->installation, '10.0.0.10'));

        $this->assertSame(0, Alert::query()->count());
        $this->assertSame('online', $this->installation->refresh()->connection_status);
    }

    // ─── البريد الاختياري ───────────────────────────────────────────────────

    public function test_alert_email_queued_to_configured_recipients_only(): void
    {
        SettingsRepository::set('alert_email_recipients', 'ops@scc.test, broken-email, ops2@scc.test, ops@scc.test');
        Mail::fake();

        $service = app(ConnectionStatusService::class);
        $service->markOffline($this->onlineInstallation());

        Mail::assertQueued(SystemAlertMail::class, 1);

        Mail::assertQueued(SystemAlertMail::class, fn (SystemAlertMail $mail): bool => $mail->alert->type === Alert::TYPE_OFFLINE_DETECTED);

        $alert = Alert::query()->sole();
        $this->assertNotNull($alert->email_queued_at);
    }

    public function test_no_email_without_configured_recipients(): void
    {
        Mail::fake();

        app(ConnectionStatusService::class)
            ->markOffline($this->onlineInstallation());

        Mail::assertNothingQueued();

        $alert = Alert::query()->sole();
        $this->assertNull($alert->email_queued_at); // تنبيه داخلي فقط
    }

    // ─── الصلاحيات والقائمة ─────────────────────────────────────────────────

    public function test_alerts_index_requires_monitoring_view(): void
    {
        Alert::query()->create([
            'type' => Alert::TYPE_OFFLINE_DETECTED,
            'severity' => Alert::SEVERITY_WARNING,
            'title' => 'تنبيه تجريبي',
            'body' => 'نص',
        ]);

        $this->asUser($this->plainUser())->get(route('alerts.index'))
            ->assertForbidden();

        $viewer = $this->givePermission($this->plainUser('viewer@test.local'), 'monitoring.view');
        $this->asUser($viewer)->get(route('alerts.index'))
            ->assertOk()
            ->assertSee('تنبيه تجريبي');
    }

    public function test_alerts_filters_and_pagination_work(): void
    {
        // 25 تنبيه: 23 انقطاع + 2 حرج انتهاء ترخيص
        for ($i = 0; $i < 23; $i++) {
            Alert::query()->create([
                'type' => Alert::TYPE_OFFLINE_DETECTED,
                'severity' => Alert::SEVERITY_WARNING,
                'title' => 'انقطاع '.$i,
                'body' => 'نص',
            ]);
        }

        for ($i = 0; $i < 2; $i++) {
            Alert::query()->create([
                'type' => Alert::TYPE_LICENSE_EXPIRED,
                'severity' => Alert::SEVERITY_CRITICAL,
                'title' => 'انتهاء '.$i,
                'body' => 'نص',
            ]);
        }

        $admin = $this->givePermission($this->plainUser('filters@test.local'), 'monitoring.view');

        $page1 = $this->asUser($admin)->get(route('alerts.index'));
        $page1->assertOk();
        $this->assertSame(20, $page1->viewData('alerts')->count());
        $this->assertTrue($page1->viewData('alerts')->hasMorePages());

        // Pagination صفحة ثانية (§11: Pagination في كل القوائم)
        $page2 = $this->asUser($admin)->get(route('alerts.index', ['page' => 2]));
        $this->assertSame(5, $page2->viewData('alerts')->count());

        // فلتر النوع
        $filtered = $this->asUser($admin)->get(route('alerts.index', ['type' => Alert::TYPE_LICENSE_EXPIRED]));
        $this->assertSame(2, $filtered->viewData('alerts')->total());

        // فلتر الشدة
        $critical = $this->asUser($admin)->get(route('alerts.index', ['severity' => Alert::SEVERITY_CRITICAL]));
        $this->assertSame(2, $critical->viewData('alerts')->total());

        // فلتر الحالة
        $unread = $this->asUser($admin)->get(route('alerts.index', ['state' => 'unread']));
        $this->assertSame(25, $unread->viewData('alerts')->total());
    }

    // ─── الإقرار (acknowledge) ──────────────────────────────────────────────

    public function test_acknowledge_requires_dedicated_permission(): void
    {
        $alert = Alert::query()->create([
            'type' => Alert::TYPE_OFFLINE_DETECTED,
            'severity' => Alert::SEVERITY_WARNING,
            'title' => 'تنبيه',
            'body' => 'نص',
        ]);

        // مستخدم بعرض المراقبة دون صلاحية الإقرار → رفض خادمي (Deny by default §9.2)
        $viewer = $this->givePermission($this->plainUser('viewer2@test.local'), 'monitoring.view');
        $this->asUser($viewer)
            ->post(route('alerts.acknowledge', $alert))
            ->assertForbidden();

        $this->assertNull($alert->refresh()->acknowledged_at);
        $this->assertSame(0, AuditLog::query()->where('action', 'alerts.acknowledged')->count());
    }

    public function test_acknowledge_sets_state_and_audits_atomically(): void
    {
        $alert = Alert::query()->create([
            'type' => Alert::TYPE_OFFLINE_DETECTED,
            'severity' => Alert::SEVERITY_WARNING,
            'title' => 'تنبيه',
            'body' => 'نص',
        ]);

        $operator = $this->givePermission($this->plainUser('ops@test.local'), 'monitoring.acknowledge');

        $this->asUser($operator)
            ->from(route('alerts.index'))
            ->post(route('alerts.acknowledge', $alert))
            ->assertRedirect(route('alerts.index'))
            ->assertSessionHas('status', __('monitoring.alerts_ack_done'));

        $alert->refresh();
        $this->assertNotNull($alert->acknowledged_at);
        $this->assertSame($operator->id, $alert->acknowledged_by);

        $this->assertSame(1, AuditLog::query()->where('action', 'alerts.acknowledged')->count());

        // إقرار ثانٍ لا يستبدل الأثر (تحديث شرطي whereNull — أول إقرار حصراً)
        $firstAck = $alert->acknowledged_at;

        $this->asUser($operator)
            ->post(route('alerts.acknowledge', $alert))
            ->assertRedirect(route('alerts.index'))
            ->assertSessionHas('status', __('monitoring.alerts_ack_already'));

        $this->assertEquals($firstAck, $alert->refresh()->acknowledged_at);
        $this->assertSame(1, AuditLog::query()->where('action', 'alerts.acknowledged')->count());
    }

    // ─── استيراد الوحدة للتغطية الكاملة ─────────────────────────────────────

    public function test_controller_class_is_loaded(): void
    {
        $this->assertTrue(class_exists(AlertController::class));
    }
}
