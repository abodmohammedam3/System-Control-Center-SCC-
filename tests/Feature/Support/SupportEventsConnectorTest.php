<?php

namespace Tests\Feature\Support;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Support\Models\SupportEvent;
use App\Modules\Support\Models\SupportSession;
use Database\Factories\SupportSessionFactory;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SignsConnectorRequests;
use Tests\TestCase;

/**
 * نقاط جلسات الدعم من القناة — M8 (مواصفات البناء §7.3/§7.6):
 * - GET /support/session/{id}: الحالة والصلاحيات المتبقية وهوية الموظف (FR-SUP-008).
 * - POST /support/session/{id}/events: تسجيل الأحداث مع فرض الـ Scopes خادمياً.
 * بنود اختبارات M8 المغطاة: لا تجاوز Scopes، لا جلسة دون موافقة/تفويض (الحالة
 * النشطة حصراً)، الجلسة تنتهي تلقائياً، Audit كامل بربط support_session_id.
 */
final class SupportEventsConnectorTest extends TestCase
{
    use SignsConnectorRequests;

    private Installation $installation;

    private InstallationCredential $credential;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installation = Installation::factory()->active()->create();
        $this->credential = InstallationCredential::factory()->create([
            'installation_id' => $this->installation->id,
        ]);
    }

    /** طلب قناة موقّع — نفس نمط اختبارات M6: get(path, headers) وpostJson(path, payload, headers). */
    private function channel(string $method, string $path, array $payload = []): TestResponse
    {
        if ($method === 'GET') {
            return $this->get($path, $this->signedHeaders($this->credential, 'GET', $path));
        }

        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($this->credential, 'POST', $path, $body);

        return $this->postJson($path, $payload, $headers);
    }

    // ─── GET حالة الجلسة ────────────────────────────────────────────────────

    public function test_get_returns_active_session_with_agent_identity_and_token(): void
    {
        $session = SupportSessionFactory::new()->active()->withScopes(['view_status', 'manage_devices'])->create([
            'installation_id' => $this->installation->id,
        ]);

        $response = $this->channel('GET', '/api/connector/v1/support/session/'.$session->id);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.session.status', 'active')
            ->assertJsonPath('data.session.agent.name', $session->agent->name)
            ->assertJsonPath('data.session.scopes.0', 'view_status');

        // الرمز المستقل قصير العمر يظهر أثناء النشاط حصراً (§7.6)
        $this->assertNotNull($response->json('data.session.session_token'));
        $this->assertNotNull($response->json('data.session.remaining_seconds'));
    }

    public function test_get_returns_null_token_when_session_ended(): void
    {
        $session = SupportSessionFactory::new()->ended()->create([
            'installation_id' => $this->installation->id,
        ]);

        $response = $this->channel('GET', '/api/connector/v1/support/session/'.$session->id);

        $response->assertOk()
            ->assertJsonPath('data.session.status', 'ended')
            ->assertJsonPath('data.session.session_token', null);
    }

    public function test_get_of_overdue_session_auto_ends_and_reports_ended(): void
    {
        $session = SupportSessionFactory::new()->overdue()->create([
            'installation_id' => $this->installation->id,
        ]);

        $response = $this->channel('GET', '/api/connector/v1/support/session/'.$session->id);

        $response->assertOk()
            ->assertJsonPath('data.session.status', 'ended');

        $this->assertSame(SupportSession::STATUS_ENDED, $session->fresh()->status);
    }

    public function test_get_of_another_installations_session_returns_not_found(): void
    {
        // IDOR — جلسة تثبيت آخر عبر اعتماد هذا التثبيت: NOT_FOUND بلا كشف (§9.1)
        $otherSession = SupportSessionFactory::new()->active()->create();

        $this->channel('GET', '/api/connector/v1/support/session/'.$otherSession->id)
            ->assertStatus(404)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_get_of_unknown_session_returns_not_found(): void
    {
        $this->channel('GET', '/api/connector/v1/support/session/01FAKESESSION000000')
            ->assertStatus(404)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    // ─── POST أحداث الجلسة — لا تجاوز Scopes ────────────────────────────────

    public function test_event_within_scope_is_recorded_with_audit_link(): void
    {
        $session = SupportSessionFactory::new()->active()->withScopes(['view_status'])->create([
            'installation_id' => $this->installation->id,
        ]);

        $this->channel('POST', '/api/connector/v1/support/session/'.$session->id.'/events', [
            'type' => 'status.viewed',
            'detail' => ['section' => 'dashboard'],
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.event.type', 'status.viewed')
            ->assertJsonPath('data.event.scope', 'view_status');

        $event = SupportEvent::query()->sole();
        $this->assertSame('connector', $event->source);
        $this->assertSame($session->id, $event->session_id);

        // Audit كامل بربط support_session_id — بنود M8 (append-only §4.14)
        $audit = AuditLog::query()->where('action', 'support.session.event')->first();
        $this->assertNotNull($audit);
        $this->assertSame('connector', $audit->actor_type);
        $this->assertSame((string) $session->id, (string) $audit->support_session_id);
        $this->assertSame($event->id, $audit->entity_id);
    }

    public function test_event_type_outside_scope_of_session_is_rejected(): void
    {
        $session = SupportSessionFactory::new()->active()->withScopes(['view_status'])->create([
            'installation_id' => $this->installation->id,
        ]);

        // نوع مشروع في القائمة المغلقة لكن نطاقه غير مشمول بجلسة view_status
        $this->channel('POST', '/api/connector/v1/support/session/'.$session->id.'/events', [
            'type' => 'maintenance.entered',
        ])->assertStatus(403)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', 'SUPPORT_SCOPE_NOT_ALLOWED');

        $this->assertSame(0, SupportEvent::query()->count());
    }

    public function test_event_type_outside_closed_whitelist_is_rejected(): void
    {
        $session = SupportSessionFactory::new()->active()->withScopes(['manage_devices'])->create([
            'installation_id' => $this->installation->id,
        ]);

        foreach (['execute_command', 'admin_all', 'read_customer_data'] as $type) {
            $this->channel('POST', '/api/connector/v1/support/session/'.$session->id.'/events', [
                'type' => $type,
            ])->assertStatus(422)
                ->assertJsonPath('ok', false)
                ->assertJsonPath('error.code', 'VALIDATION_ERROR');
        }

        $this->assertSame(0, SupportEvent::query()->count());
    }

    public function test_event_on_ended_session_is_rejected(): void
    {
        $session = SupportSessionFactory::new()->ended()->withScopes(['view_status'])->create([
            'installation_id' => $this->installation->id,
        ]);

        $this->channel('POST', '/api/connector/v1/support/session/'.$session->id.'/events', [
            'type' => 'status.viewed',
        ])->assertStatus(409)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', 'SESSION_NOT_ACTIVE');

        $this->assertSame(0, SupportEvent::query()->count());
    }

    /** «الجلسة تنتهي تلقائياً» — حدث متأخر عن المدة ينهيها ثم يرفض. */
    public function test_overdue_active_session_auto_ends_on_event_attempt(): void
    {
        $session = SupportSessionFactory::new()->overdue()->withScopes(['view_status'])->create([
            'installation_id' => $this->installation->id,
        ]);

        $this->channel('POST', '/api/connector/v1/support/session/'.$session->id.'/events', [
            'type' => 'status.viewed',
        ])->assertStatus(409)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', 'SESSION_NOT_ACTIVE');

        $this->assertSame(SupportSession::STATUS_ENDED, $session->fresh()->status);
        $this->assertSame(SupportSession::END_REASON_AUTO_EXPIRED, $session->fresh()->ended_reason);
        $this->assertNull($session->fresh()->session_token_encrypted);
        $this->assertSame(0, SupportEvent::query()->count());
    }

    public function test_all_five_scopes_cover_their_event_types(): void
    {
        // تغطية كل Scope من القائمة المغلقة — حدث واحد لكل نطاق يمر
        $pairs = [
            'view_status' => 'status.viewed',
            'view_logs_redacted' => 'logs.viewed',
            'manage_devices' => 'device.blocked',
            'toggle_maintenance' => 'maintenance.entered',
            'manage_features' => 'feature.disabled',
        ];

        foreach ($pairs as $scope => $type) {
            $session = SupportSessionFactory::new()->active()->withScopes([$scope])->create([
                'installation_id' => $this->installation->id,
            ]);

            $this->channel('POST', '/api/connector/v1/support/session/'.$session->id.'/events', [
                'type' => $type,
            ])->assertOk()
                ->assertJsonPath('ok', true)
                ->assertJsonPath('data.event.scope', $scope);
        }

        $this->assertSame(5, SupportEvent::query()->count());
    }

    public function test_event_detail_size_limit_is_enforced(): void
    {
        $session = SupportSessionFactory::new()->active()->withScopes(['view_status'])->create([
            'installation_id' => $this->installation->id,
        ]);

        $bigDetail = ['blob' => str_repeat('x', 5000)];

        $this->channel('POST', '/api/connector/v1/support/session/'.$session->id.'/events', [
            'type' => 'status.viewed',
            'detail' => $bigDetail,
        ])->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    public function test_heartbeat_exposes_active_sessions_with_agent_and_token(): void
    {
        $session = SupportSessionFactory::new()->active()->withScopes(['view_status'])->create([
            'installation_id' => $this->installation->id,
        ]);

        $response = $this->channel('POST', '/api/connector/v1/heartbeat', [
            'health' => 'ok',
        ]);

        $response->assertOk();

        $sessions = $response->json('data.support_sessions');
        $this->assertCount(1, $sessions);
        $this->assertSame($session->id, $sessions[0]['id']);
        $this->assertSame($session->agent->name, $sessions[0]['agent_name']);
        $this->assertSame(['view_status'], $sessions[0]['scopes']);
        $this->assertNotNull($sessions[0]['session_token']);
    }

    public function test_heartbeat_excludes_ended_sessions(): void
    {
        SupportSessionFactory::new()->ended()->create([
            'installation_id' => $this->installation->id,
        ]);

        $response = $this->channel('POST', '/api/connector/v1/heartbeat', [
            'health' => 'ok',
        ]);

        $response->assertOk();
        $this->assertSame([], $response->json('data.support_sessions'));
    }
}
