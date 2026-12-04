<?php

namespace App\Modules\Support\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Support\Models\SupportAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * إلغاء تفويض مسبق — M8 (بند اختبارات M8: «إلغاء التفويض يمنع الاستخدام»، §4.12).
 * الإلغاء فوري خادمياً: أي جلسة لاحقة تحاول الاستناد لهذا التفويض ترفض،
 * والجلسات المعتمدة به مسبقاً لا تتراجع (موثقة وقتها وفق §4.12 كل استخدام بذاته).
 */
final class RevokeSupportAuthorizationAction
{
    public function __invoke(User $actor, SupportAuthorization $authorization, string $reason, ?string $ip = null, ?string $userAgent = null): SupportAuthorization
    {
        return DB::transaction(function () use ($actor, $authorization, $reason, $ip, $userAgent): SupportAuthorization {
            $fresh = SupportAuthorization::query()->findOrFail($authorization->getKey());

            if ($fresh->revoked_at !== null) {
                throw ValidationException::withMessages([
                    'authorization' => __('support.authorization_already_revoked'),
                ]);
            }

            $fresh->forceFill([
                'revoked_at' => now(),
                'revoked_by' => $actor->getAuthIdentifier(),
                'revoke_reason' => trim($reason) !== '' ? trim($reason) : null,
            ])->save();

            AuditLogger::log('support.authorization.revoked', SupportAuthorization::class, (string) $fresh->getKey(), [
                'revoked_at' => null,
            ], [
                'revoked_at' => $fresh->revoked_at?->clone()->utc()->toIso8601String(),
                'revoke_reason' => mb_substr(trim($reason), 0, 300),
            ], [
                'installation_uid' => $fresh->installation?->uid,
            ], $ip, $userAgent, null, $actor);

            return $fresh;
        });
    }
}
