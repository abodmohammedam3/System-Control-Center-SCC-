<?php

namespace App\Modules\Licensing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Licensing\Models\License;
use App\Modules\Licensing\Models\LicenseEvent;
use App\Modules\Licensing\Services\LicenseSigner;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * إبطال الترخيص — انتقال نهائي لا رجعة فيه (خطة التنفيذ §7: revoked نهائية).
 * يسمح من أي حالة غير نهائية (draft/active/grace/suspended) — الإبطال إجراء
 * إداري نهائي؛ السبب إلزامي، وإعادة التوقيع بحالة revoked تجعل الرمز مرفوضًا محليًا
 * عند أول اتصال، وبعد انتهاء السماح ينتهي محليًا دون اتصال.
 * رفض الإبطال من حالة نهائية يُسجل خارج المعاملة ليبقى الأثر.
 */
final class RevokeLicenseAction
{
    public function __invoke(?User $actor, License $license, string $reason): License
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => __('licensing.reason_required'),
            ]);
        }

        $old = $license->status;

        if (! in_array('revoked', License::TRANSITIONS[$old], true)) {
            AuditLogger::log('licenses.status_rejected', License::class, (string) $license->id, [
                'status' => $old,
            ], [
                'attempted' => 'revoked',
            ], [
                'reason' => 'already_revoked',
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            LicenseEvent::query()->create([
                'license_id' => $license->id,
                'type' => 'status_rejected',
                'actor_id' => $actor?->id,
                'actor_type' => $actor instanceof User ? 'user' : 'system',
                'payload' => ['from' => $old, 'attempted' => 'revoked', 'reason' => 'already_revoked'],
                'occurred_at' => now(),
            ]);

            throw ValidationException::withMessages([
                'status' => __('licensing.already_revoked'),
            ]);
        }

        return DB::transaction(function () use ($actor, $license, $reason, $old): License {
            $license->forceFill([
                'status' => 'revoked',
                'revoked_at' => now(),
                'revoked_reason' => $reason,
                'version' => $license->version + 1,
            ])->save();

            // إعادة التوقيع بحالة revoked — القرار المحلي في Connector يرفضه فورًا
            LicenseSigner::sign($license);

            LicenseEvent::query()->create([
                'license_id' => $license->id,
                'type' => 'revoked',
                'actor_id' => $actor?->id,
                'actor_type' => $actor instanceof User ? 'user' : 'system',
                'payload' => [
                    'from' => $old,
                    'reason' => $reason,
                    'version' => $license->version,
                    'kid' => $license->last_issued_token_kid,
                ],
                'occurred_at' => now(),
            ]);

            AuditLogger::log('licenses.status_changed', License::class, (string) $license->id, [
                'status' => $old,
            ], [
                'status' => 'revoked',
            ], [
                'reason' => $reason,
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            return $license;
        });
    }
}
