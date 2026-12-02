<?php

namespace App\Modules\Licensing\Services;

use App\Modules\Features\Services\EffectiveFeatures;
use App\Modules\Licensing\Models\License;
use App\Modules\Licensing\Models\SigningKey;
use App\Support\Crypto\Ed25519;
use Illuminate\Support\Carbon;

/**
 * موقّع التراخيص — رمز ترخيص موقّع EdDSA/Ed25519 (خطة التنفيذ §4.8، مواصفات البناء §7.5):
 * - الصيغة JWS Compact: base64url(header).base64url(payload).base64url(signature).
 * - التوقيع على ASCII(header.payload) بمفتاح SCC الخاص — الخاص لا يترك SCC أبدًا.
 * - المحتوى: installation_uid, product, status, starts_at, ends_at, grace_period_days,
 *   features[], limits{}, license_version, issued_at, kid.
 * - kid في الترويسة والمحتوى يدعم التدوير (§4.8).
 * - لا يُسجل المفتاح الخاص ولا الرمز الكامل في Audit (قاعدة 0.1-10، §8).
 */
final class LicenseSigner
{
    /** توقيع الترخيص: حفظ الرمز وkid ولقطة الميزات الفعالة وقت التوقيع على النموذج. */
    public static function sign(License $license): string
    {
        $key = SigningKeyService::ensureActive();
        $claims = self::claims($license, $key->kid);
        $token = self::tokenFromClaims($claims, $key);

        $license->forceFill([
            'signed_token' => $token,
            'last_issued_token_kid' => $key->kid,
            // لقطة الميزات الفعالة وقت التوقيع — للعرض والتدقيق (نفس قيم الرمز)
            'features' => $claims['features'],
        ])->save();

        return $token;
    }

    /** بناء الرمز دون كتابة — مستخدم في الاختبارات وواجهة المعاينة. */
    public static function buildToken(License $license, ?SigningKey $key = null): string
    {
        $key ??= SigningKeyService::ensureActive();

        return self::tokenFromClaims(self::claims($license, $key->kid), $key);
    }

    /** تركيب الرمز من ادعاءات جاهزة — JWS compact بترويسة EdDSA/kid. */
    private static function tokenFromClaims(array $claims, SigningKey $key): string
    {
        $header = [
            'alg' => 'EdDSA',
            'typ' => 'JWT',
            'kid' => $key->kid,
        ];

        $signingInput = self::b64Url((string) json_encode($header, JSON_UNESCAPED_SLASHES))
            .'.'
            .self::b64Url((string) json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $signature = Ed25519::sign($signingInput, $key->privateKeyBytes());

        return $signingInput.'.'.self::b64Url($signature);
    }

    /**
     * محتوى الرمز (Claims) وفق مواصفات البناء §7.5 — أزمنة ISO-8601 UTC.
     *
     * @return array<string, mixed>
     */
    public static function claims(License $license, ?string $kid = null): array
    {
        $license->loadMissing(['installation.product', 'installation.customer']);

        $limits = $license->limits ?? [];

        $claims = [
            'jti' => $license->id,
            'installation_uid' => $license->installation->uid,
            'product' => $license->installation->product->code,
            'status' => $license->status,
            'starts_at' => $license->starts_at->clone()->utc()->toIso8601String(),
            'ends_at' => $license->ends_at->clone()->utc()->toIso8601String(),
            'grace_period_days' => $license->grace_period_days,
            'features' => EffectiveFeatures::enabledKeys($license->installation),
            'limits' => [
                'max_devices' => $limits['max_devices'] ?? null,
                'max_users' => $limits['max_users'] ?? null,
            ],
            'license_version' => $license->version,
            'issued_at' => Carbon::now()->utc()->toIso8601String(),
        ];

        if ($kid !== null) {
            $claims['kid'] = $kid;
        }

        return $claims;
    }

    /** base64url بلا حشوة (RFC 7515 §2). */
    public static function b64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /** فك base64url (يتحقق من الطول الصحيح بعد الحشوة). */
    public static function b64UrlDecode(string $encoded): ?string
    {
        $remainder = strlen($encoded) % 4;

        if ($remainder === 1) {
            return null;
        }

        $padded = $encoded.($remainder === 0 ? '' : str_repeat('=', 4 - $remainder));
        $decoded = base64_decode(strtr($padded, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
