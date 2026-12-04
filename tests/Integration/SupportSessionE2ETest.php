<?php

namespace Tests\Integration;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\CustomerContact;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Settings\Services\SettingsRepository;
use App\Modules\Support\Mail\SupportSessionApprovalMail;
use App\Modules\Support\Models\SupportEvent;
use App\Modules\Support\Models\SupportSession;
use Database\Factories\LicenseFactory;
use Database\Factories\SupportAuthorizationFactory;
use Illuminate\Support\Facades\Mail;
use Scc\Connector\Client\SccConnectorClient;
use Scc\Connector\Config\SccConnectorConfig;
use Tests\TestCase;

/**
 * E2E جلسة الدعم عبر حزمة العميل الحقيقية — معيار قبول M8:
 * «جلسة حقيقية على Demo App بصلاحيات محددة وموافقة موثقة».
 * المسار الكامل: طلب من الإدارة ← رابط موقّع إلى جهة اتصال العميل ← قبول ←
 * بدء الموظف ← ظهور الجلسة في النبضة (FR-SUP-008) ← جلب الحالة عبر العميل ←
 * حدث ضمن Scopes يمر وحدث خارجها يرفض خادمياً ← الإنهاء الإداري ← أمر
 * end_support_session يصل عبر Polling ← GET يعيد جلسة منهية بلا رمز.
 */
final class SupportSessionE2ETest extends TestCase
{
    private Installation $installation;

    private InstallationCredential $credential;

    private SccConnectorClient $client;

    private User $agent;

    private User $ops;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installation = Installation::factory()->active()->create();
        LicenseFactory::new()->active()->create(['installation_id' => $this->installation->id]);

        $this->credential = InstallationCredential::factory()->create([
            'installation_id' => $this->installation->id,
        ]);

        $this->client = (new SccConnectorClient(
            new SccConnectorConfig('http://scc.test', $this->credential->key_id, (string) $this->credential->secret_encrypted),
        ))->withTransport(function (string $method, string $path, array $headers, string $body) {
            $response = $this->call($method, $path, [], [], [], $this->transformHeadersToServerVars($headers), $body);

            return (array) $response->json();
        });

        $this->agent = $this->userWithRole('support_agent', 'agent@test.local');
        $this->ops = $this->userWithRole('operations_manager', 'ops@test.local');

        CustomerContact::factory()->create([
            'customer_id' => $this->installation->customer_id,
            'type' => 'legal',
            'email' => 'contact@customer.example',
        ]);
    }

    public function test_full_support_session_with_documented_approval_and_scope_enforcement(): void
    {
        Mail::fake();

        // 1) طلب جلسة من الإدارة — بصلاحيات محددة (Scopes مغلقة §7.6)
        $this->asUser($this->ops)->post(route('support.sessions.store'), [
            'installation_id' => $this->installation->id,
            'agent_id' => $this->agent->id,
            'scopes' => ['view_status', 'toggle_maintenance'],
            'reason' => 'تشخيص حي عبر Demo App — موافقة موثقة',
            'duration' => 60,
        ])->assertRedirect();

        $session = SupportSession::query()->sole();
        $this->assertSame('awaiting_approval', $session->status);

        // 2) الرابط الموقّع يصل إلى جهة اتصال العميل — الموافقة موثقة (معيار القبول)
        $approvalUrl = '';
        Mail::assertQueued(SupportSessionApprovalMail::class, function (SupportSessionApprovalMail $mail) use (&$approvalUrl): bool {
            $approvalUrl = $mail->approvalUrl;

            return $mail->hasTo('contact@customer.example');
        });
        $this->assertNotSame('', $approvalUrl);

        $this->get($approvalUrl)->assertOk()->assertSee('toggle_maintenance', false);
        $this->post($approvalUrl, ['decision' => 'approve']);
        $this->assertSame('approved', $session->fresh()->status);

        // 3) البدء من الموظف المكلَّف — «active عند أول دخول للموظف» (§7.6)
        $this->asUser($this->agent)->post(route('support.sessions.start', $session))->assertRedirect();
        $this->assertSame('active', $session->fresh()->status);

        // 4) النبضة تظهر الجلسة النشطة وهوية الموظف ورمزها قصير العمر (FR-SUP-008)
        $heartbeat = $this->client->heartbeat(['health' => 'ok', 'connector_version' => '1.0.0']);
        $this->assertTrue($heartbeat['ok']);
        $active = $heartbeat['data']['support_sessions'];
        $this->assertCount(1, $active);
        $this->assertSame($session->id, $active[0]['id']);
        $this->assertSame($this->agent->name, $active[0]['agent_name']);
        $this->assertSame(['view_status', 'toggle_maintenance'], $active[0]['scopes']);
        $this->assertNotEmpty($active[0]['session_token']);

        // 5) GET حالة الجلسة عبر العميل
        $fetched = $this->client->supportSession($session->id);
        $this->assertTrue($fetched['ok']);
        $this->assertSame('active', $fetched['data']['session']['status']);
        $this->assertGreaterThan(0, $fetched['data']['session']['remaining_seconds']);

        // 6) حدث ضمن Scopes يُقبل ويُسجل بربط الجلسة في Audit
        $inScope = $this->client->reportSupportEvent($session->id, 'status.viewed', ['section' => 'health']);
        $this->assertTrue($inScope['ok']);
        $this->assertSame('view_status', $inScope['data']['event']['scope']);

        // 7) حدث خارج Scopes يرفض خادمياً — لا تجاوز (بند M8)
        $outOfScope = $this->client->reportSupportEvent($session->id, 'device.blocked');
        $this->assertFalse($outOfScope['ok']);
        $this->assertSame('SUPPORT_SCOPE_NOT_ALLOWED', $outOfScope['error']['code']);

        // 8) الإنهاء الإداري — يصرف أمر end_support_session (القائمة البيضاء §7.4)
        $this->asUser($this->ops)
            ->post(route('support.sessions.terminate', $session), ['reason' => 'إنهاء موثق بعد التشخيص'])
            ->assertRedirect();
        $this->assertSame('terminated', $session->fresh()->status);

        // 9) النظام المستهدف يسحب الأمر عبر Polling
        $polled = $this->client->pollCommands();
        $this->assertTrue($polled['ok']);
        $endCommands = array_values(array_filter($polled['data']['commands'],
            fn (array $command) => $command['type'] === 'end_support_session'));
        $this->assertCount(1, $endCommands);
        $this->client->reportCommandResult($endCommands[0]['id'], 'succeeded', ['token_cleared' => true]);

        // 10) GET يعيد جلسة منهية — بلا رمز (ينتهي الرمز عند الإنهاء §7.6)
        $final = $this->client->supportSession($session->id);
        $this->assertSame('terminated', $final['data']['session']['status']);
        $this->assertNull($final['data']['session']['session_token']);

        // 11) Audit الكامل: طلب → رابط → موافقة → بدء → حدث → إنهاء
        $actions = AuditLog::query()
            ->where('entity_id', (string) $session->id)
            ->orWhere('support_session_id', (string) $session->id)
            ->pluck('action')->all();

        foreach ([
            'support.session.requested',
            'support.session.link_issued',
            'support.session.approved',
            'support.session.started',
            'support.session.terminated',
        ] as $expected) {
            $this->assertContains($expected, $actions, "Audit ناقص: $expected");
        }

        $eventAudit = AuditLog::query()
            ->where('action', 'support.session.event')
            ->where('support_session_id', (string) $session->id)->first();
        $this->assertNotNull($eventAudit);
    }

    public function test_package_client_reports_scope_rejection_before_any_event_storage(): void
    {
        Mail::fake();

        // جلسة معتمدة عبر تفويض مسبق بنطاق واحد فقط — ثم محاولة حدث خارج النطاق
        SettingsRepository::set('support_preauthorization_enabled', true, $this->ops);

        $authorization = SupportAuthorizationFactory::new()
            ->forInstallation($this->installation)
            ->withScopes(['view_status'])
            ->create();

        $this->asUser($this->ops)->post(route('support.sessions.store'), [
            'installation_id' => $this->installation->id,
            'agent_id' => $this->agent->id,
            'scopes' => ['view_status'],
            'reason' => 'جلسة تفويض مسبق عبر الحزمة',
            'duration' => 30,
            'authorization_id' => (string) $authorization->id,
        ])->assertRedirect();

        $session = SupportSession::query()->sole();
        $this->asUser($this->agent)->post(route('support.sessions.start', $session))->assertRedirect();

        $rejected = $this->client->reportSupportEvent($session->id, 'maintenance.exited');
        $this->assertFalse($rejected['ok']);
        $this->assertSame('SUPPORT_SCOPE_NOT_ALLOWED', $rejected['error']['code']);

        $this->assertSame(0, SupportEvent::query()->count());
    }
}
