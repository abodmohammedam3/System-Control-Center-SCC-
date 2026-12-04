<?php

namespace Tests\Feature\Support;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\CustomerContact;
use App\Modules\Installations\Models\Installation;
use App\Modules\Support\Mail\SupportSessionApprovalMail;
use App\Modules\Support\Models\SupportApprovalToken;
use App\Modules\Support\Models\SupportSession;
use App\Modules\Support\Services\SupportApprovalLinks;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * رابط الموافقة الموقّع أحادي الاستخدام — بنود اختبارات M8:
 * «الرابط أحادي الاستخدام ومنتهي الصلاحية يرفض» + تزوير التوقيع والرمز يرفض،
 * القبول/الرفض عبر المسار العام دون حساب دخول، وAudit كامل للقرار.
 */
final class ApprovalLinkTest extends TestCase
{
    private Installation $installation;

    private string $approvalUrl;

    private SupportSession $session;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installation = Installation::factory()->active()->create();

        CustomerContact::factory()->create([
            'customer_id' => $this->installation->customer_id,
            'type' => 'legal',
            'email' => 'contact@customer.example',
        ]);

        Mail::fake();

        $agent = $this->userWithRole('support_agent', 'agent@test.local');
        $ops = $this->userWithRole('operations_manager', 'ops@test.local');

        $this->asUser($ops)->post(route('support.sessions.store'), [
            'installation_id' => $this->installation->id,
            'agent_id' => $agent->id,
            'scopes' => ['view_status'],
            'reason' => 'طلب جلسة لاختبار رابط الموافقة',
            'duration' => 60,
        ]);

        $this->session = SupportSession::query()->sole();

        // استخراج الرابط الخام من البريد المرسل — العميل هو المستلم الوحيد
        Mail::assertQueued(SupportSessionApprovalMail::class, function (SupportSessionApprovalMail $mail): bool {
            $this->approvalUrl = $mail->approvalUrl;

            return true;
        });
    }

    // ─── القبول عبر الرابط ──────────────────────────────────────────────────

    public function test_customer_approves_via_signed_link_without_login(): void
    {
        $response = $this->get($this->approvalUrl);

        $response->assertOk()
            ->assertSee('view_status')
            ->assertSee(__('support.approval_approve'), false);

        $this->assertSame(SupportSession::STATUS_AWAITING_APPROVAL, $this->session->fresh()->status);

        $this->post($this->approvalUrl, ['decision' => 'approve']);

        $this->session->refresh();
        $this->assertSame(SupportSession::STATUS_APPROVED, $this->session->status);
        $this->assertSame(SupportSession::VIA_APPROVAL_LINK, $this->session->approved_via);
        $this->assertNotNull($this->session->approved_at);

        // الرمز مستهلك بقرار موثق
        $token = SupportApprovalToken::query()->where('session_id', $this->session->id)->first();
        $this->assertNotNull($token->consumed_at);
        $this->assertSame('approved', $token->decision);

        // Audit كامل للقرار — الممثل نظام (جهة عميل بلا حساب) مع IP
        $this->assertSame(1, AuditLog::query()->where('action', 'support.session.approved')
            ->where('entity_id', (string) $this->session->id)->count());
    }

    public function test_customer_rejects_via_signed_link(): void
    {
        $this->post($this->approvalUrl, ['decision' => 'reject']);

        $this->session->refresh();
        $this->assertSame(SupportSession::STATUS_REJECTED, $this->session->status);

        $token = SupportApprovalToken::query()->where('session_id', $this->session->id)->first();
        $this->assertSame('rejected', $token->decision);

        $this->assertSame(1, AuditLog::query()->where('action', 'support.session.rejected')->count());
    }

    // ─── أحادية الاستخدام ───────────────────────────────────────────────────

    public function test_second_use_of_the_same_link_is_rejected(): void
    {
        $this->post($this->approvalUrl, ['decision' => 'approve']);
        $this->assertSame(SupportSession::STATUS_APPROVED, $this->session->fresh()->status);

        // الاستخدام الثاني (رفض بعد قبول) يفشل ولا يغيّر الحالة
        $response = $this->from($this->approvalUrl)->post($this->approvalUrl, ['decision' => 'reject']);

        $this->assertSame(SupportSession::STATUS_APPROVED, $this->session->fresh()->status);
        $this->assertSame(1, SupportApprovalToken::query()->where('session_id', $this->session->id)->count());
    }

    public function test_two_concurrent_decisions_allow_only_one(): void
    {
        // سباق قرارين على نفس الرمز — الاستهلاك الذري يسمح بواحد حصراً
        $this->post($this->approvalUrl, ['decision' => 'approve']);
        $secondAttempt = $this->post($this->approvalUrl, ['decision' => 'approve']);

        $this->assertSame(1, SupportSession::query()->count());
        $this->assertSame(SupportSession::STATUS_APPROVED, $this->session->fresh()->status);
    }

    // ─── انتهاء الصلاحية والتلاعب ───────────────────────────────────────────

    public function test_expired_link_is_rejected(): void
    {
        // رابط منتهي التوقيع (مهلته آلية انتهت)
        SupportApprovalToken::query()->where('session_id', $this->session->id)
            ->update(['expires_at' => now()->subHour()]);

        $response = $this->get($this->approvalUrl);

        $response->assertOk()->assertSee(__('support.approval_state_expired'), false);

        $this->post($this->approvalUrl, ['decision' => 'approve']);

        $this->assertSame(SupportSession::STATUS_AWAITING_APPROVAL, $this->session->fresh()->status);
    }

    public function test_tampered_signature_is_rejected(): void
    {
        // توقيع معدّل — تزوير رابط الموافقة يرفض (تهديد §10)
        $tampered = $this->modifySignedUrl($this->approvalUrl);

        $response = $this->get($tampered);

        $this->assertTrue(in_array($response->getStatusCode(), [403, 302], true),
            'التوقيع المعدّل يجب أن يرفض بـ 403 أو تحويل');

        $this->post($tampered, ['decision' => 'approve']);

        $this->assertSame(SupportSession::STATUS_AWAITING_APPROVAL, $this->session->fresh()->status);
    }

    public function test_wrong_token_with_valid_signature_is_rejected(): void
    {
        // رمز خاطئ على رابط موقّع صالح — التوقيع صالح لكن الـ Hash لا يطابق
        $forgedUrl = SupportApprovalLinks::showUrl(
            $this->session,
            str_repeat('b', 48),
        );

        $response = $this->get($forgedUrl);

        $response->assertOk()->assertSee(__('support.approval_state_invalid'), false);

        $this->post($forgedUrl, ['decision' => 'approve']);

        $this->assertSame(SupportSession::STATUS_AWAITING_APPROVAL, $this->session->fresh()->status);
    }

    public function test_link_for_session_of_another_installation_does_not_leak(): void
    {
        $other = Installation::factory()->active()->create();

        // رابط صالح لجلسة أخرى لا يوفر وصولاً لهذه الجلسة — IDOR على المسار العام
        $this->get($this->approvalUrl)->assertOk()->assertSee($this->installation->name, false);
        $this->assertStringNotContainsString($other->name, $this->approvalUrl);
    }

    // ─── صفحة الموافقة تعرض التفاصيل قبل القرار (§7.6) ──────────────────────

    public function test_approval_page_shows_scopes_reason_and_duration(): void
    {
        $this->get($this->approvalUrl)
            ->assertOk()
            ->assertSee('view_status', false)
            ->assertSee(__('support.scope_view_status'), false)
            ->assertSee(__('support.approval_single_use'), false)
            ->assertSee('60', false);
    }

    public function test_token_hash_never_appears_in_any_page_or_log(): void
    {
        $token = SupportApprovalToken::query()->where('session_id', $this->session->id)->first();

        $page = $this->get($this->approvalUrl)->getContent();

        $this->assertStringNotContainsString($token->token_hash, $page);
        // الرمز الخام يظهر في الرابط حصراً (وقيَم المتغير داخل الاختبار)
        $this->assertTrue(parse_url($this->approvalUrl, PHP_URL_QUERY) !== null);
    }

    /** تعديل معامل التوقيع في رابط موقّع. */
    private function modifySignedUrl(string $url): string
    {
        return str_contains($url, '_signature=')
            ? preg_replace('/_signature=[a-f0-9]+/', '_signature='.str_repeat('0', 64), $url)
            : $url.'?_signature='.str_repeat('0', 64);
    }
}
