<?php

namespace App\Modules\Installations\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * إنشاء اعتماد Connector جديد للتثبيت — يتطلب صلاحية credentials.create.
 * السر يولَّد عشوائياً (32 بايت)، يُخزَّن مشفراً في السكون، ويُعاد نصاً
 * مرة واحدة فقط ليعرض في الواجهة ثم لا يُسترجع إطلاقاً (خطة التنفيذ §4.8).
 * سجل التدقيق لا يحتوي السر ولا أي جزء منه — يوثق key_id العام فقط.
 *
 * @return array{credential: InstallationCredential, secret: string}
 */
final class CreateInstallationCredentialAction
{
    public function __invoke(User $actor, Installation $installation, ?string $expiresAt = null): array
    {
        $secret = bin2hex(random_bytes(32));

        $credential = $installation->credentials()->create([
            'key_id' => 'scc_'.Str::ulid()->toBase32(),
            'secret_encrypted' => $secret,
            'status' => 'active',
            'expires_at' => $expiresAt !== null && trim($expiresAt) !== '' ? Carbon::parse($expiresAt) : null,
        ]);

        AuditLogger::log('credentials.created', InstallationCredential::class, (string) $credential->id, null, [
            'key_id' => $credential->key_id,
            'installation_id' => $installation->id,
            'status' => $credential->status,
            'has_expiry' => $credential->expires_at !== null,
        ], [
            'uid' => $installation->uid,
        ], request()?->ip(), request()?->userAgent());

        return ['credential' => $credential, 'secret' => $secret];
    }
}
