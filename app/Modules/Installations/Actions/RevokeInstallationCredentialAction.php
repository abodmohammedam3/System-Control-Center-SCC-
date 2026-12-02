<?php

namespace App\Modules\Installations\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use Illuminate\Validation\ValidationException;

/**
 * إلغاء اعتماد — نهائي ولا رجعة فيه (revoked حالة نهائية).
 * الإلغاء يمنع استخدامه خادمياً فوراً عبر isUsable()، ويُستخدم عند الاختراق المشتبه،
 * أو بعد انتهاء التداخل عند التدوير، أو عند فصل التثبيت.
 */
final class RevokeInstallationCredentialAction
{
    public function __invoke(User $actor, Installation $installation, InstallationCredential $credential, string $reason): InstallationCredential
    {
        if ($credential->installation_id !== $installation->id) {
            throw ValidationException::withMessages([
                'credential' => __('installations.credential_not_of_installation'),
            ]);
        }

        if ($credential->status === 'revoked') {
            throw ValidationException::withMessages([
                'credential' => __('installations.credential_already_revoked'),
            ]);
        }

        $old = $credential->status;

        $credential->forceFill([
            'status' => 'revoked',
            'revoked_at' => now(),
            'revoked_reason' => $reason,
        ])->save();

        AuditLogger::log('credentials.revoked', InstallationCredential::class, (string) $credential->id, [
            'status' => $old,
        ], [
            'status' => 'revoked',
            'key_id' => $credential->key_id,
        ], [
            'reason' => $reason,
            'uid' => $installation->uid,
        ], request()?->ip(), request()?->userAgent());

        return $credential;
    }
}
