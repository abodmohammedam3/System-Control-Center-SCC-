<?php

namespace App\Modules\Support\Actions;

use App\Connector\Models\ConnectorCommand;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Support\Models\SupportSession;
use App\Modules\Support\Services\SupportApprovalLinks;
use Illuminate\Support\Carbon;

/**
 * الانتهاء التلقائي — M8 (بند الاختبارات: «الجلسة تنتهي تلقائياً»؛ §11 المهام المجدولة):
 * - awaiting_approval تجاوز مهلة الموافقة → expired (§6.4: expired = انتهاء مهلة الموافقة).
 * - approved لم تبدأ خلال مهلة الموافقة → expired (تفويض معلق لا يبقى بلا نهاية — ADR-023).
 * - active تجاوز expires_at → ended تلقائياً (ended_by=null نظام) مع أمر
 *   end_support_session للنظام المستهدف ليوقف رمز الجلسة محلياً (§7.6).
 * يعمل كل دقيقة عبر المجدول ويدوياً في الاختبارات. كل انتقال يوثق في Audit.
 */
final class ExpireSupportSessionsAction
{
    /** @return array{expired_approvals: int, expired_approved: int, auto_ended: int} */
    public function __invoke(): array
    {
        $counts = ['expired_approvals' => 0, 'expired_approved' => 0, 'auto_ended' => 0];

        // 1) طلبات لم يقرر فيها العميل خلال مهلة الرابط → expired
        SupportSession::query()
            ->where('status', SupportSession::STATUS_AWAITING_APPROVAL)
            ->where('approval_deadline_at', '<', now())
            ->chunkById(200, function ($sessions) use (&$counts): void {
                foreach ($sessions as $session) {
                    $this->transition($session, SupportSession::STATUS_EXPIRED, 'approval_deadline');
                    $counts['expired_approvals']++;
                }
            });

        // 2) معتمدة لم يبدأها الموظف خلال مهلة الموافقة → expired (لا تفويض معلق بلا نهاية)
        $ttlHours = SupportApprovalLinks::approvalTtlHours();
        $startDeadline = now()->subHours($ttlHours);

        SupportSession::query()
            ->where('status', SupportSession::STATUS_APPROVED)
            ->where('approved_at', '<', $startDeadline)
            ->chunkById(200, function ($sessions) use (&$counts): void {
                foreach ($sessions as $session) {
                    $this->transition($session, SupportSession::STATUS_EXPIRED, 'start_deadline');
                    $counts['expired_approved']++;
                }
            });

        // 3) نشطة تجاوزت المدة → ended آلياً + أمر إيقاف الرمز المحلي
        SupportSession::query()
            ->where('status', SupportSession::STATUS_ACTIVE)
            ->where('expires_at', '<', now())
            ->chunkById(200, function ($sessions) use (&$counts): void {
                foreach ($sessions as $session) {
                    ConnectorCommand::query()->create([
                        'installation_id' => $session->installation_id,
                        'type' => 'end_support_session',
                        'payload' => [
                            'session_id' => (string) $session->getKey(),
                            'reason' => 'duration_expired',
                        ],
                        'status' => 'pending',
                        'created_by' => null,
                        'expires_at' => Carbon::now()->addHours(24),
                    ]);

                    $this->transition($session, SupportSession::STATUS_ENDED, SupportSession::END_REASON_AUTO_EXPIRED);
                    $counts['auto_ended']++;
                }
            });

        return $counts;
    }

    private function transition(SupportSession $session, string $targetStatus, string $reason): void
    {
        if (! $session->canTransitionTo($targetStatus)) {
            return; // سباق مع انتقال متوازٍ — الآلة ترفضه بدل تعديل مزدوج
        }

        $updates = [
            'status' => $targetStatus,
            'ended_at' => now(),
            'ended_reason' => $reason,
            // الرمز ينتهي تلقائياً عند الانتهاء الآلي (§7.6)
            'session_token_encrypted' => null,
        ];

        if ($targetStatus === SupportSession::STATUS_ENDED) {
            $updates['ended_by'] = null; // نظام — انتهاء آلي
        }

        $session->forceFill($updates)->save();

        AuditLogger::log(
            'support.session.'.$targetStatus,
            SupportSession::class,
            (string) $session->getKey(),
            ['status' => $session->getOriginal('status')],
            ['status' => $targetStatus, 'ended_reason' => $reason],
            [
                'automatic' => true,
                'installation_uid' => $session->installation?->uid,
            ],
            null,
            null,
            null,
            null,
        );
    }
}
