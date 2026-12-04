<?php

namespace App\Modules\Support\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Support\Models\SupportApprovalToken;
use App\Modules\Support\Models\SupportSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * إلغاء جلسة قبل البدء — M8 (§6.4: requested/awaiting_approval/approved → cancelled).
 * للموظف المكلَّف أو الطالب أو الإدارة. الرمز المعلق يستهلك ذرياً حتى لا يُستخدم بعد الإلغاء.
 */
final class CancelSupportSessionAction
{
    public function __invoke(User $actor, SupportSession $session, ?string $ip = null, ?string $userAgent = null): SupportSession
    {
        return DB::transaction(function () use ($actor, $session, $ip, $userAgent): SupportSession {
            $fresh = SupportSession::query()->findOrFail($session->getKey());

            if (! $fresh->canTransitionTo(SupportSession::STATUS_CANCELLED)) {
                AuditLogger::log('support.session.status_rejected', SupportSession::class, (string) $fresh->getKey(), [
                    'status' => $fresh->status,
                ], [
                    'attempted' => SupportSession::STATUS_CANCELLED,
                ], [
                    'operation' => 'cancel',
                ], $ip, $userAgent, null, $actor);

                throw ValidationException::withMessages([
                    'status' => __('support.invalid_transition', ['from' => $fresh->status, 'to' => SupportSession::STATUS_CANCELLED]),
                ]);
            }

            // استهلاك أي رمز موافقة معلق — الإلغاء يمنع استخدامه لاحقاً
            SupportApprovalToken::query()
                ->where('session_id', $fresh->getKey())
                ->whereNull('consumed_at')
                ->update([
                    'consumed_at' => now(),
                    'decision' => 'cancelled',
                ]);

            $fresh->forceFill([
                'status' => SupportSession::STATUS_CANCELLED,
                'ended_at' => now(),
                'ended_by' => $actor->getAuthIdentifier(),
                'ended_reason' => 'cancelled',
            ])->save();

            AuditLogger::log('support.session.cancelled', SupportSession::class, (string) $fresh->getKey(), [
                'status' => $fresh->getOriginal('status'),
            ], [
                'status' => SupportSession::STATUS_CANCELLED,
            ], [
                'installation_uid' => $fresh->installation?->uid,
            ], $ip, $userAgent, null, $actor);

            return $fresh;
        });
    }
}
