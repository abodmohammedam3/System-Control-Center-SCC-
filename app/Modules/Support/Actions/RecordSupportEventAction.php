<?php

namespace App\Modules\Support\Actions;

use App\Connector\Support\ConnectorError;
use App\Connector\Support\ConnectorException;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Installation;
use App\Modules\Support\Models\SupportEvent;
use App\Modules\Support\Models\SupportSession;
use Illuminate\Support\Facades\DB;

/**
 * تسجيل حدث دعم من القناة — M8 (مواصفات البناء §7.3: POST /support/session/{id}/events؛
 * §7.6: كل حدث يُسجَّل بربطه بـ support_session_id).
 * الضوابط الخادمية (بند اختبارات M8 «لا تجاوز Scopes»):
 * - الجلسة حصراً لتثبيت الاعتماد المصادق — جلسة تثبيت آخر تُعيد NOT_FOUND بلا كشف (IDOR §9.1).
 * - الجلسة يجب أن تكون active ولم تجاوز expires_at — تجاوزها ينهيها آلياً ثم يرفض.
 * - نوع الحدث من القائمة المغلقة لكل Scope، والـ Scope يجب أن يغطيه Scopes الجلسة.
 * كل حدث صالح يخزن في support_events ويُسجل في audit_logs بـ support_session_id —
 * كلاهما داخل معاملة واحدة (§0.1-11).
 */
final class RecordSupportEventAction
{
    public function __invoke(Installation $installation, string $sessionId, string $type, ?array $detail): SupportEvent
    {
        $scope = SupportEvent::scopeForType($type);

        if ($scope === null) {
            // نوع خارج القائمة المغلقة — يرفض في SCC ويتجاهله Connector عند الاستلام (§7.6)
            throw new ConnectorException(
                ConnectorError::ValidationError,
                'نوع حدث الدعم غير مسموح.',
            );
        }

        $detailJson = $detail === null ? null : (string) json_encode($detail, JSON_UNESCAPED_UNICODE);

        if ($detailJson !== null && strlen($detailJson) > 1024) {
            // بيانات وصفية فقط ≤ 1KB — لا محتوى سجلات ولا بيانات تشغيلية (FR-DB-005)
            throw new ConnectorException(ConnectorError::ValidationError, 'تفاصيل الحدث تتجاوز الحجم المسموح.');
        }

        // تجاوز المدة أثناء الطلب — الانتهاء التلقائي يطبق فوراً خارج المعاملة (بند M8:
        // تنتهي تلقائياً) لأن الاستثناء اللاحق يرفض الطلب ولا يتراجع عن الانتهاء المسجل
        $preCheck = SupportSession::query()
            ->whereKey($sessionId)
            ->where('installation_id', $installation->getKey())
            ->first();

        if ($preCheck !== null
            && $preCheck->status === SupportSession::STATUS_ACTIVE
            && $preCheck->expires_at !== null
            && $preCheck->expires_at->isPast()) {
            $this->autoEnd($preCheck, $installation);
        }

        return DB::transaction(function () use ($installation, $sessionId, $type, $scope, $detail): SupportEvent {
            /** @var SupportSession|null $session */
            $session = SupportSession::query()
                ->whereKey($sessionId)
                ->where('installation_id', $installation->getKey())
                ->lockForUpdate()
                ->first();

            // جلسة غير موجودة أو لتثبيت آخر — نفس الرد بلا كشف عن وجودها (IDOR §9.1)
            if ($session === null) {
                throw new ConnectorException(ConnectorError::NotFound, 'جلسة الدعم غير موجودة لهذا التثبيت.');
            }

            if ($session->status !== SupportSession::STATUS_ACTIVE) {
                throw new ConnectorException(ConnectorError::SessionNotActive, 'جلسة الدعم غير نشطة.');
            }

            // لا تجاوز Scopes — النطاق المغطى يجب أن يكون ضمن Scopes الجلسة حصراً
            if (! in_array($scope, $session->scopes ?? [], true)) {
                throw new ConnectorException(ConnectorError::SupportScopeNotAllowed, 'النطاق المطلوب غير مشمول في صلاحيات الجلسة.');
            }

            /** @var SupportEvent $event */
            $event = SupportEvent::query()->create([
                'session_id' => $session->getKey(),
                'type' => $type,
                'scope' => $scope,
                'detail' => $detail,
                'source' => 'connector',
                'occurred_at' => now(),
            ]);

            AuditLogger::logConnector(
                'support.session.event',
                SupportEvent::class,
                (string) $event->getKey(),
                null,
                [
                    'type' => $type,
                    'scope' => $scope,
                ],
                [
                    'installation_uid' => $installation->uid,
                ],
                (string) $session->getKey(),
            );

            return $event;
        });
    }

    /** إنهاء آلي فوري لتجاوز انتهاء المدة مع حدث متأخر — نفس منطق ExpireSupportSessionsAction. */
    private function autoEnd(SupportSession $session, Installation $installation): void
    {
        $session->forceFill([
            'status' => SupportSession::STATUS_ENDED,
            'ended_at' => now(),
            'ended_by' => null,
            'ended_reason' => SupportSession::END_REASON_AUTO_EXPIRED,
            'session_token_encrypted' => null,
        ])->save();

        AuditLogger::logConnector(
            'support.session.ended',
            SupportSession::class,
            (string) $session->getKey(),
            ['status' => SupportSession::STATUS_ACTIVE],
            ['status' => SupportSession::STATUS_ENDED, 'ended_reason' => SupportSession::END_REASON_AUTO_EXPIRED],
            ['automatic' => true, 'installation_uid' => $installation->uid],
            (string) $session->getKey(),
        );
    }
}
