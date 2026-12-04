<?php

namespace App\Connector\Http\Controllers;

use App\Connector\Http\Requests\SupportEventRequest;
use App\Connector\Support\ConnectorError;
use App\Connector\Support\Envelope;
use App\Modules\Installations\Models\Installation;
use App\Modules\Support\Actions\RecordSupportEventAction;
use App\Modules\Support\Models\SupportSession;
use Illuminate\Http\Request;

/**
 * نقاط جلسات الدعم من القناة — M8 (مواصفات البناء §7.3، §7.6):
 * - GET /support/session/{id}: حالة الجلسة وصلاحياتها المتبقية وهوية الموظف
 *   (FR-SUP-008) — النظام المستهدف يعرضها داخل التطبيق.
 * - POST /support/session/{id}/events: تسجيل العمليات المنفذة أثناء الجلسة
 *   مع فرض الـ Scopes خادمياً (بند M8: لا تجاوز Scopes).
 * الربط بالتثبيت من الاعتماد المصادق حصراً — جلسة تثبيت آخر NOT_FOUND (IDOR).
 */
final class SupportSessionsController
{
    public function show(Request $request, string $sessionId)
    {
        /** @var Installation $installation */
        $installation = $request->attributes->get('connector.installation');

        /** @var SupportSession|null $session */
        $session = SupportSession::query()
            ->whereKey($sessionId)
            ->where('installation_id', $installation->getKey())
            ->with('agent:id,name')
            ->first();

        if ($session === null) {
            return Envelope::fail(ConnectorError::NotFound, 'جلسة الدعم غير موجودة لهذا التثبيت.');
        }

        // تجاوز المدة أثناء القراءة — انتهاء آلي فوري قبل إعلان الحالة (بند M8: تنتهي تلقائياً)
        if ($session->status === SupportSession::STATUS_ACTIVE
            && $session->expires_at !== null
            && $session->expires_at->isPast()) {
            $this->expireNow($session);
            $session->refresh();
        }

        return Envelope::ok([
            'session' => [
                'id' => (string) $session->getKey(),
                'status' => $session->status,
                'agent' => [
                    // هوية الموظف تُعرض داخل النظام المستهدف (FR-SUP-008)
                    'name' => $session->agent?->name,
                ],
                'scopes' => $session->scopes ?? [],
                'reason' => $session->reason,
                'started_at' => $session->started_at?->clone()->utc()->toIso8601String(),
                'expires_at' => $session->expires_at?->clone()->utc()->toIso8601String(),
                'remaining_seconds' => $session->remainingSeconds(),
                // الرمز المستقل قصير العمر — يظهر أثناء النشاط حصراً عبر القناة المصادقة (§7.6)
                'session_token' => $session->status === SupportSession::STATUS_ACTIVE
                    ? $session->session_token_encrypted
                    : null,
            ],
        ]);
    }

    public function events(SupportEventRequest $request, string $sessionId, RecordSupportEventAction $action)
    {
        /** @var Installation $installation */
        $installation = $request->attributes->get('connector.installation');

        $event = $action(
            $installation,
            $sessionId,
            (string) $request->input('type'),
            $request->input('detail'),
        );

        return Envelope::ok([
            'event' => [
                'id' => (string) $event->getKey(),
                'type' => $event->type,
                'scope' => $event->scope,
                'occurred_at' => $event->occurred_at?->clone()->utc()->toIso8601String(),
            ],
        ]);
    }

    /** إنهاء آلي فوري عند قراءة جلسة تجاوزت مدتها (نفس منطق ExpireSupportSessionsAction). */
    private function expireNow(SupportSession $session): void
    {
        SupportSession::query()
            ->whereKey($session->getKey())
            ->where('status', SupportSession::STATUS_ACTIVE)
            ->where('expires_at', '<', now())
            ->update([
                'status' => SupportSession::STATUS_ENDED,
                'ended_at' => now(),
                'ended_by' => null,
                'ended_reason' => SupportSession::END_REASON_AUTO_EXPIRED,
                'session_token_encrypted' => null,
            ]);
    }
}
