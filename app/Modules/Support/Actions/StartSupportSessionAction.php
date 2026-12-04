<?php

namespace App\Modules\Support\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Support\Models\SupportSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * بدء الجلسة من موظف الدعم — M8 (مواصفات البناء §7.6):
 * «تتحول الجلسة إلى approved ثم active عند أول دخول للموظف». البدء للموظف
 * المكلَّف بالجلسة حصراً (agent_id) — مدير المنصة يتجاوز عبر Gate::before.
 * عند البدء يولَّد رمز الجلسة المستقل قصير العمر (§7.6): Hash يخزن خادمياً،
 * والخام يمر عبر قناة Connector المصادقة حصراً (heartbeat/session) ليعرضه
 * النظام المستهدف — ولا يُسجل في Audit (تنقيح SENSITIVE_KEYS).
 */
final class StartSupportSessionAction
{
    public function __invoke(User $actor, SupportSession $session, ?string $ip = null, ?string $userAgent = null): SupportSession
    {
        if ((string) $session->agent_id !== (string) $actor->getAuthIdentifier()) {
            throw ValidationException::withMessages([
                'session' => __('support.only_assigned_agent'),
            ]);
        }

        // فحص مسبق خارج المعاملة — سجل الرفض يجب أن يبقى بعد Rollback (§7، نمط ADR-019)
        $fresh = SupportSession::query()->findOrFail($session->getKey());

        if (! $fresh->canTransitionTo(SupportSession::STATUS_ACTIVE)) {
            AuditLogger::log('support.session.status_rejected', SupportSession::class, (string) $fresh->getKey(), [
                'status' => $fresh->status,
            ], [
                'attempted' => SupportSession::STATUS_ACTIVE,
            ], [
                'operation' => 'start',
            ], $ip, $userAgent, null, $actor);

            throw ValidationException::withMessages([
                'status' => __('support.invalid_transition', ['from' => $fresh->status, 'to' => SupportSession::STATUS_ACTIVE]),
            ]);
        }

        return DB::transaction(function () use ($actor, $session, $ip, $userAgent): SupportSession {
            $fresh = SupportSession::query()->findOrFail($session->getKey());

            if (! $fresh->canTransitionTo(SupportSession::STATUS_ACTIVE)) {
                // سباق انتقال متوازٍ — رفض بلا سجل مكرر (الفحص المسبق سجله)
                throw ValidationException::withMessages([
                    'status' => __('support.invalid_transition', ['from' => $fresh->status, 'to' => SupportSession::STATUS_ACTIVE]),
                ]);
            }

            $rawSessionToken = bin2hex(random_bytes(32));

            $fresh->forceFill([
                'status' => SupportSession::STATUS_ACTIVE,
                'started_at' => now(),
                'expires_at' => now()->addMinutes($fresh->requested_duration_min),
                'session_token_encrypted' => $rawSessionToken,
            ])->save();

            AuditLogger::log('support.session.started', SupportSession::class, (string) $fresh->getKey(), [
                'status' => SupportSession::STATUS_APPROVED,
            ], [
                'status' => SupportSession::STATUS_ACTIVE,
                'expires_at' => $fresh->expires_at?->clone()->utc()->toIso8601String(),
            ], [
                'installation_uid' => $fresh->installation?->uid,
            ], $ip, $userAgent, null, $actor);

            return $fresh;
        });
    }
}
