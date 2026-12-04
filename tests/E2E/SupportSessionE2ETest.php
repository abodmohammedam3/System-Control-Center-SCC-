<?php

namespace Tests\E2E;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\CustomerContact;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Support\Mail\SupportSessionApprovalMail;
use App\Modules\Support\Models\SupportSession;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\SignsConnectorRequests;
use Tests\TestCase;

/**
 * E2E-D — الدعم (خطة التنفيذ §9.2-D):
 * «طلب، موافقة، بدء، Scope مسموح، Scope مرفوض، انتهاء، مراجعة Audit» —
 * موافقة العميل عبر الرابط الموقّع أحادي الاستخدام (بلا حساب)، وفرض Scopes
 * خادمياً على قناة Connector، ومسار كامل موثق في Audit.
 */
final class SupportSessionE2ETest extends TestCase
{
    use SignsConnectorRequests;

    #[Test]
    public function full_support_session_from_request_to_ended_with_scope_enforcement(): void
    {
        $installation = Installation::factory()->active()->create();
        $credential = InstallationCredential::factory()->create(['installation_id' => $installation->id]);

        // جهة اتصال العميل — مستلم رابط الموافقة (بلا حساب في SCC)
        CustomerContact::factory()->create([
            'customer_id' => $installation->customer_id,
            'type' => 'legal',
            'email' => 'contact@e2e-support.example',
        ]);

        Mail::fake();

        $agent = $this->userWithRole('support_agent', 'e2e-agent@test.local');
        $ops = $this->userWithRole('operations_manager', 'e2e-support-ops@test.local');

        // ─── 1) طلب الجلسة ────────────────────────────────────────────────
        $this->asUser($ops)->post(route('support.sessions.store'), [
            'installation_id' => $installation->id,
            'agent_id' => $agent->id,
            'scopes' => ['view_status', 'toggle_maintenance'],
            'reason' => 'تشخيص حالة الخدمة بعد شكوى العميل',
            'duration' => 60,
        ])->assertRedirect();

        $session = SupportSession::query()->sole();
        // الطلب يصرف رابط الموافقة فوراً — الحالة awaiting_approval (§6.4)
        $this->assertSame(SupportSession::STATUS_AWAITING_APPROVAL, $session->status);

        // ─── 2) رابط الموافقة الموقّع أحادي الاستخدام إلى جهة العميل ─────
        $approvalUrl = '';
        Mail::assertQueued(SupportSessionApprovalMail::class, function (SupportSessionApprovalMail $mail) use (&$approvalUrl): bool {
            $approvalUrl = $mail->approvalUrl;

            return true;
        });
        $this->assertNotEmpty($approvalUrl);

        // ─── 3) موافقة العميل بلا تسجيل دخول ─────────────────────────────
        $this->get($approvalUrl)->assertOk();
        $this->post($approvalUrl, ['decision' => 'approve'])->assertRedirect();
        $this->assertSame(SupportSession::STATUS_APPROVED, $session->refresh()->status);
        $this->assertNotNull(AuditLog::query()->where('action', 'support.session.approved')
            ->where('entity_id', (string) $session->id)->first());

        // ─── 4) بدء الجلسة بواسطة الموظف المكلَّف ─────────────────────────
        $this->asUser($agent)->post(route('support.sessions.start', $session))->assertRedirect();
        $this->assertSame(SupportSession::STATUS_ACTIVE, $session->refresh()->status);
        $this->assertNotNull($session->started_at);

        // ─── 5) القناة: حالة الجلسة تعرض هوية الموظف والـ Scopes (FR-SUP-008)
        $sessionPath = '/api/connector/v1/support/session/'.$session->id;
        $this->signedGet($sessionPath, $credential)
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.session.status', 'active')
            ->assertJsonPath('data.session.agent.name', $agent->name)
            ->assertJsonPath('data.session.scopes.0', 'view_status');

        // ─── 6) حدث ضمن Scopes → مقبول وموثق ─────────────────────────────
        $this->signedPost($sessionPath.'/events', $credential, [
            'type' => 'status.viewed',
            'note' => 'عرض حالة النظام',
        ])->assertStatus(200)
            ->assertJsonPath('ok', true);

        // ─── 7) حدث خارج Scopes → SUPPORT_SCOPE_NOT_ALLOWED ──────────────
        // toggle_maintenance ممنوح؛ device.blocked يخدم scope manage_devices غير الممنوح
        $this->signedPost($sessionPath.'/events', $credential, [
            'type' => 'device.blocked',
            'note' => 'محاولة تجاوز النطاق',
        ])->assertStatus(403)
            ->assertJsonPath('error.code', 'SUPPORT_SCOPE_NOT_ALLOWED');

        // ─── 8) انتهاء الجلسة يدوياً بواسطة الموظف ────────────────────────
        $this->asUser($agent)->post(route('support.sessions.end', $session), [
            'reason' => 'انتهى التشخيص — لا حاجة للاستمرار',
        ])->assertRedirect();

        $this->assertSame(SupportSession::STATUS_ENDED, $session->refresh()->status);

        // حدث بعد الانتهاء → SESSION_NOT_ACTIVE (فرض الحالة خادمياً)
        $this->signedPost($sessionPath.'/events', $credential, ['type' => 'status.viewed'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'SESSION_NOT_ACTIVE');

        // ─── 9) مراجعة Audit: المسار كامل من الطلب إلى الانتهاء ──────────
        foreach (['support.session.requested', 'support.session.link_issued', 'support.session.approved', 'support.session.started', 'support.session.ended'] as $action) {
            $this->assertNotNull(
                AuditLog::query()->where('action', $action)->where('entity_id', (string) $session->id)->first(),
                "Audit action [$action] missing on the support E2E path",
            );
        }
    }

    /** POST موقّع — الجسم مطابق حرفياً لما يوقّعه Connector */
    private function signedPost(string $path, InstallationCredential $credential, array $payload)
    {
        $body = $this->connectorBody($payload);
        $headers = $this->signedHeaders($credential, 'POST', $path, $body);

        return $this->postJson($path, $payload, $headers);
    }

    private function signedGet(string $path, InstallationCredential $credential)
    {
        // get() لا getJson(): getJson يرسل جسم JSON فارغاً ولا يطابق sha256('') الموقَّع
        $headers = $this->signedHeaders($credential, 'GET', $path);

        return $this->get($path, $headers);
    }
}
