<?php

namespace App\Modules\Licensing\Services;

use App\Modules\Licensing\Models\SigningKey;
use App\Support\Crypto\Ed25519;
use Illuminate\Support\Facades\DB;

/**
 * خدمة مفاتيح توقيع التراخيص (خطة التنفيذ §4.8):
 * - يولّد زوج Ed25519 عبر التنفيذ الداخلي (SCC-ADR-018 — بلا حزم خارجية).
 * - المفتاح الخاص يبقى في SCC فقط مشفرًا في السكون؛ العام hex/base64url للتوزيع.
 * - kid فريد يدعم التدوير: التدوير (M4 الإصدار الأساسي: rotate()) يعتّق المفتاح النشط
 *   ويولّد بديلًا؛ المفاتيح المتقاعدة تبقى للتحقق من الرموز القديمة عبر kid.
 * - لا إنشاء أو حذف عبر HTTP — هذه الخدمة هي النقطة الوحيدة.
 */
final class SigningKeyService
{
    /** إنشاء المفتاح النشط إن لم يوجد، أو إرجاع الموجود — ذرّي بمعاملة DB. */
    public static function ensureActive(): SigningKey
    {
        return DB::transaction(function (): SigningKey {
            $existing = SigningKey::query()->active()->orderByDesc('created_at')->first();

            if ($existing !== null) {
                return $existing;
            }

            return self::generate();
        });
    }

    /** توليد مفتاح جديد وتفعيله مع اعتقاد أي مفتاح نشط قائم (تدوير). */
    public static function generate(): SigningKey
    {
        [$secret, $public] = Ed25519::keypair();

        return DB::transaction(function () use ($secret, $public): SigningKey {
            // مفتاح نشط واحد فقط في كل لحظة — اعتقاد القائم قبل إدخال الجديد
            SigningKey::query()->active()->get()->each(function (SigningKey $key): void {
                $key->forceFill([
                    'status' => 'retired',
                    'retired_at' => now(),
                ])->save();
            });

            $kid = 'scc-'.bin2hex(random_bytes(8));

            return SigningKey::query()->forceCreate([
                'kid' => $kid,
                'algorithm' => 'ed25519',
                'public_key_hex' => bin2hex($public),
                // encrypted cast يشفر القيمة في السكون — ال hex فقط لا يكشف شيئًا
                'private_key_encrypted' => bin2hex($secret),
                'status' => 'active',
            ]);
        });
    }

    /** جلب مفتاح بالـ kid (للتحقق من الرموز القديمة بعد التدوير). */
    public static function byKid(string $kid): ?SigningKey
    {
        return SigningKey::query()->where('kid', $kid)->first();
    }
}
