<?php

namespace App\Modules\Installations\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\ValidationException;

/**
 * تدوير اعتماد — يتطلب صلاحية credentials.create (نفس دورة إنشاء سر جديد).
 * ينشئ اعتماداً جديداً بنشط ويعيّن القديم rotating مع فترة تداخل قصيرة
 * (config scc.credentials.rotation_overlap_hours، افتراضي 48 ساعة) يظل خلالها صالحاً —
 * بذلك يعمل مفتاحان أثناء التدوير دون توقف Connector (خطة التنفيذ §4.8).
 * السر الجديد يُعرض مرة واحدة؛ القديم يمكن إلغاؤه يدوياً قبل انتهاء التداخل.
 *
 * @return array{credential: InstallationCredential, secret: string}
 */
final class RotateInstallationCredentialAction
{
    public function __invoke(User $actor, Installation $installation, InstallationCredential $credential, string $reason): array
    {
        if ($credential->installation_id !== $installation->id) {
            throw ValidationException::withMessages([
                'credential' => __('installations.credential_not_of_installation'),
            ]);
        }

        if ($credential->status === 'revoked') {
            throw ValidationException::withMessages([
                'credential' => __('installations.credential_revoked_terminal'),
            ]);
        }

        $overlapHours = (int) Config::get('scc.credentials.rotation_overlap_hours', 48);

        // إن كان الاعتماد قيد التدوير بالفعل فتدويره ثانية يمتد فترة التداخل من الآن
        $credential->forceFill([
            'status' => 'rotating',
            'rotated_at' => now(),
            'expires_at' => now()->addHours($overlapHours),
        ])->save();

        $result = (new CreateInstallationCredentialAction)($actor, $installation);

        AuditLogger::log('credentials.rotated', InstallationCredential::class, (string) $credential->id, [
            'status' => 'active',
        ], [
            'status' => 'rotating',
            'new_key_id' => $result['credential']->key_id,
            'overlap_hours' => $overlapHours,
        ], [
            'reason' => $reason,
            'uid' => $installation->uid,
        ], request()?->ip(), request()?->userAgent());

        return $result;
    }
}
