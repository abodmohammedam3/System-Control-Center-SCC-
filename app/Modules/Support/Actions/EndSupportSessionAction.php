<?php

namespace App\Modules\Support\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Support\Models\SupportSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * إنهاء الجلسة يدوياً من موظف الدعم المكلَّف — M8 (§6.4: active → ended).
 * الإنهاء اليدوي يوقف الرمز محلياً في Connector عبر أمر end_support_session
 * من القائمة البيضاء (§7.4) — يُصرف في TerminateSupportSessionAction للإدارة.
 */
final class EndSupportSessionAction
{
    public function __invoke(User $actor, SupportSession $session, ?string $ip = null, ?string $userAgent = null): SupportSession
    {
        if ((string) $session->agent_id !== (string) $actor->getAuthIdentifier()
            && (string) $session->requested_by !== (string) $actor->getAuthIdentifier()) {
            throw ValidationException::withMessages([
                'session' => __('support.only_assigned_agent'),
            ]);
        }

        return DB::transaction(function () use ($actor, $session, $ip, $userAgent): SupportSession {
            $fresh = SupportSession::query()->findOrFail($session->getKey());

            if (! $fresh->canTransitionTo(SupportSession::STATUS_ENDED)) {
                AuditLogger::log('support.session.status_rejected', SupportSession::class, (string) $fresh->getKey(), [
                    'status' => $fresh->status,
                ], [
                    'attempted' => SupportSession::STATUS_ENDED,
                ], [
                    'operation' => 'end',
                ], $ip, $userAgent, null, $actor);

                throw ValidationException::withMessages([
                    'status' => __('support.invalid_transition', ['from' => $fresh->status, 'to' => SupportSession::STATUS_ENDED]),
                ]);
            }

            // الرمز ينتهي تلقائياً عند الإنهاء (§7.6) — يُفرَّغ فوراً
            $fresh->forceFill([
                'status' => SupportSession::STATUS_ENDED,
                'ended_at' => now(),
                'ended_by' => $actor->getAuthIdentifier(),
                'ended_reason' => SupportSession::END_REASON_MANUAL,
                'session_token_encrypted' => null,
            ])->save();

            AuditLogger::log('support.session.ended', SupportSession::class, (string) $fresh->getKey(), [
                'status' => $fresh->getOriginal('status'),
            ], [
                'status' => SupportSession::STATUS_ENDED,
                'ended_reason' => SupportSession::END_REASON_MANUAL,
            ], [
                'installation_uid' => $fresh->installation?->uid,
            ], $ip, $userAgent, null, $actor);

            return $fresh;
        });
    }
}
