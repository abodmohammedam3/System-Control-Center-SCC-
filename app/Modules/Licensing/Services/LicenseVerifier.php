<?php

namespace App\Modules\Licensing\Services;

use App\Support\Crypto\Ed25519;
use Illuminate\Support\Carbon;

/**
 * المتحقق المحلي من رمز الترخيص — مكوّن نقي بلا شبكة وبلا قاعدة بيانات
 * (خطة التنفيذ §4.5/§4.8، مواصفات البناء §7.5):
 * - التحقق من بنية الرمز (JWS Compact) والترويسة (alg=EdDSA).
 * - التحقق من توقيع Ed25519 على ASCII(header.payload) بالمفتاح العام المعطى.
 * - فحص ربط التثبيت: رفض ترخيص تثبيت آخر عند تمرير expectedInstallationUid.
 * - القرار الزمني: active قبل ends_at؛ grace بين ends_at وends_at+grace؛
 *   expired بعده — وحده الوقت يحدد السماح دون أي اتصال (شرط قبول M4).
 * - حالة الرمز الإدارية: revoked دائم الرفض؛ suspended يمنع التشغيل ما لم
 *   تنتهِ فترة الترخيص كاملة (عندها القرار expired).
 *
 * يُستخدم لاحقًا داخل حزمة Connector (M6) بنفس المنطق — لا يعتمد على Eloquent.
 */
final class LicenseVerifier
{
    /**
     * التحقق الكامل وإصدار القرار.
     *
     * @param  string  $publicKey  المفتاح العام الخام (32 بايت)
     * @param  Carbon|null  $now  وقت الفحص — الآن افتراضيًا (UTC)
     * @param  string|null  $expectedInstallationUid  ربط إلزامي عند تمريره
     */
    public static function verify(
        string $token,
        string $publicKey,
        ?Carbon $now = null,
        ?string $expectedInstallationUid = null,
    ): LicenseDecision {
        $now ??= Carbon::now();

        $claims = self::parseAndVerify($token, $publicKey);

        if ($claims === null) {
            return new LicenseDecision(false, LicenseDecision::MALFORMED);
        }

        // فحص الربط قبل التوقيع؟ لا — التوقيع أولًا: رمز معدّل لا يُقبل حتى لو طابق الربط
        $signatureValid = Ed25519::verify(
            (string) self::signatureOf($token),
            self::signingInputOf($token),
            $publicKey,
        );

        if (! $signatureValid) {
            return new LicenseDecision(false, LicenseDecision::INVALID_SIGNATURE, $claims);
        }

        if ($expectedInstallationUid !== null
            && ($claims['installation_uid'] ?? null) !== $expectedInstallationUid) {
            // رفض ترخيص تثبيت آخر — بند اختبارات M4
            return new LicenseDecision(
                true,
                LicenseDecision::WRONG_INSTALLATION,
                $claims,
                ['license_belongs_to_another_installation'],
            );
        }

        return self::decide($claims, $now);
    }

    /** بنية صحيحة وادعاءات مفهومة — دون فحص التوقيع. */
    private static function parseAndVerify(string $token, string $publicKey): ?array
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            return null;
        }

        [$headerB64, $payloadB64, $signatureB64] = $parts;

        $headerJson = LicenseSigner::b64UrlDecode($headerB64);
        $payloadJson = LicenseSigner::b64UrlDecode($payloadB64);

        if ($headerJson === null || $payloadJson === null || $signatureB64 === '') {
            return null;
        }

        $header = json_decode($headerJson, true);
        $payload = json_decode($payloadJson, true);

        if (! is_array($header) || ! is_array($payload)) {
            return null;
        }

        // الخوارزمية مثبتة خادميًا — رفض أي alg آخر (منع alg confusion)
        if (($header['alg'] ?? null) !== 'EdDSA') {
            return null;
        }

        if (! isset($payload['installation_uid'], $payload['ends_at'], $payload['status'])) {
            return null;
        }

        if (mb_strlen($signatureB64) > 10000 || mb_strlen($payloadJson) > 65536) {
            return null;
        }

        return $payload;
    }

    private static function signingInputOf(string $token): string
    {
        $parts = explode('.', $token);

        return $parts[0].'.'.$parts[1];
    }

    private static function signatureOf(string $token): ?string
    {
        $parts = explode('.', $token);

        return LicenseSigner::b64UrlDecode($parts[2] ?? '');
    }

    /**
     * القرار الزمني/الإداري — ترتيب الأسبقية:
     * revoked (نهائي) → انتهاء كامل بعد السماح (الوقت يفرض نفسه) →
     * suspended (إداري؛ ينتهي عمليًا بانتهاء الفترة) → قبل البداية →
     * active → grace مع تحذير.
     *
     * @param  array<string, mixed>  $claims
     */
    private static function decide(array $claims, Carbon $now): LicenseDecision
    {
        $status = (string) $claims['status'];

        try {
            $endsAt = Carbon::parse((string) $claims['ends_at']);
            $startsAt = isset($claims['starts_at']) ? Carbon::parse((string) $claims['starts_at']) : null;
        } catch (\Throwable) {
            return new LicenseDecision(true, LicenseDecision::MALFORMED, $claims);
        }

        $graceDays = max(0, (int) ($claims['grace_period_days'] ?? 0));
        $graceEndsAt = $endsAt->copy()->addDays($graceDays);

        // 1) الإبطال نهائي — يتجاوز أي حساب زمني
        if ($status === 'revoked') {
            return new LicenseDecision(true, LicenseDecision::REVOKED, $claims);
        }

        // 2) الوقت أسبق من التعليق: انتهاء كامل بعد السماح يوقف النظام محليًا
        //    حتى لو قال الرمز suspended (قيد معروف: التعليق يصل عند عودة الاتصال فقط،
        //    لكن انتهاء الترخيص محليًا لا يحتاج اتصالًا — خطة التنفيذ §4.5)
        if ($now->gt($graceEndsAt)) {
            return new LicenseDecision(true, LicenseDecision::EXPIRED, $claims, ['license_period_and_grace_elapsed']);
        }

        // 3) التعليق الإداري يمنع التشغيل
        if ($status === 'suspended') {
            return new LicenseDecision(true, LicenseDecision::SUSPENDED, $claims);
        }

        // 4) الإبطال عبر إصدار مسودة غير مفعلة — لا تشغيل
        if ($status === 'draft') {
            return new LicenseDecision(true, LicenseDecision::UNACTIVATED, $claims);
        }

        // 5) قبل بداية الفترة
        if ($startsAt !== null && $now->lt($startsAt)) {
            return new LicenseDecision(true, LicenseDecision::PENDING_START, $claims);
        }

        // 6) ضمن الفترة أو فترة السماح
        if ($now->gt($endsAt)) {
            return new LicenseDecision(true, LicenseDecision::GRACE, $claims, [
                'within_grace_period',
            ]);
        }

        return new LicenseDecision(true, LicenseDecision::VALID, $claims);
    }
}
