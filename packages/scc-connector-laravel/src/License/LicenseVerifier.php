<?php

namespace Scc\Connector\License;

/**
 * المتحقق المحلي من رمز الترخيص — النسخة المحمولة داخل حزمة Connector.
 * منطق مطابق لـ App\Modules\Licensing\Services\LicenseVerifier في SCC
 * لكن بلا Eloquent ولا Carbon: أدخل فقط DateTimeImmutable اختيارياً.
 *
 * القرار الزمني/الإداري — أسبقية القرار:
 * revoked (نهائي) → انتهاء كامل بعد السماح (الوقت يفرض نفسه) →
 * suspended (إداري) → draft → قبل البداية → active → grace مع تحذير.
 */
final class LicenseVerifier
{
    public static function verify(
        string $token,
        string $publicKey,
        ?\DateTimeImmutable $now = null,
        ?string $expectedInstallationUid = null,
    ): LicenseDecision {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        $claims = self::parse($token);

        if ($claims === null) {
            return new LicenseDecision(false, LicenseDecision::MALFORMED);
        }

        $parts = explode('.', $token);
        $signingInput = $parts[0].'.'.$parts[1];
        $signature = self::b64UrlDecode($parts[2] ?? '');

        if ($signature === null || ! Ed25519::verify($signature, $signingInput, $publicKey)) {
            return new LicenseDecision(false, LicenseDecision::INVALID_SIGNATURE, $claims);
        }

        if ($expectedInstallationUid !== null
            && ($claims['installation_uid'] ?? null) !== $expectedInstallationUid) {
            return new LicenseDecision(true, LicenseDecision::WRONG_INSTALLATION, $claims, [
                'license_belongs_to_another_installation',
            ]);
        }

        return self::decide($claims, $now);
    }

    /** بنية صحيحة وادعاءات مفهومة — دون فحص التوقيع. */
    private static function parse(string $token): ?array
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            return null;
        }

        $headerJson = self::b64UrlDecode($parts[0]);
        $payloadJson = self::b64UrlDecode($parts[1]);

        if ($headerJson === null || $payloadJson === null || $parts[2] === '') {
            return null;
        }

        $header = json_decode($headerJson, true);
        $payload = json_decode($payloadJson, true);

        if (! is_array($header) || ! is_array($payload)) {
            return null;
        }

        // الخوارزمية مثبتة — رفض أي alg آخر (منع alg confusion)
        if (($header['alg'] ?? null) !== 'EdDSA') {
            return null;
        }

        if (! isset($payload['installation_uid'], $payload['ends_at'], $payload['status'])) {
            return null;
        }

        if (mb_strlen($parts[2]) > 10000 || mb_strlen($payloadJson) > 65536) {
            return null;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private static function decide(array $claims, \DateTimeImmutable $now): LicenseDecision
    {
        $status = (string) $claims['status'];

        try {
            $endsAt = new \DateTimeImmutable((string) $claims['ends_at']);
            $startsAt = isset($claims['starts_at']) ? new \DateTimeImmutable((string) $claims['starts_at']) : null;
        } catch (\Throwable) {
            return new LicenseDecision(true, LicenseDecision::MALFORMED, $claims);
        }

        $graceDays = max(0, (int) ($claims['grace_period_days'] ?? 0));
        $graceEndsAt = $endsAt->modify('+'.$graceDays.' days');

        // 1) الإبطال نهائي — يتجاوز أي حساب زمني
        if ($status === 'revoked') {
            return new LicenseDecision(true, LicenseDecision::REVOKED, $claims);
        }

        // 2) الوقت أسبق من التعليق — الانتهاء محلي لا يحتاج اتصال
        if ($now > $graceEndsAt) {
            return new LicenseDecision(true, LicenseDecision::EXPIRED, $claims, [
                'license_period_and_grace_elapsed',
            ]);
        }

        // 3) التعليق الإداري يمنع التشغيل
        if ($status === 'suspended') {
            return new LicenseDecision(true, LicenseDecision::SUSPENDED, $claims);
        }

        // 4) مسودة غير مفعلة
        if ($status === 'draft') {
            return new LicenseDecision(true, LicenseDecision::UNACTIVATED, $claims);
        }

        // 5) قبل بداية الفترة
        if ($startsAt !== null && $now < $startsAt) {
            return new LicenseDecision(true, LicenseDecision::PENDING_START, $claims);
        }

        // 6) ضمن الفترة أو فترة السماح
        if ($now > $endsAt) {
            return new LicenseDecision(true, LicenseDecision::GRACE, $claims, [
                'within_grace_period',
            ]);
        }

        return new LicenseDecision(true, LicenseDecision::VALID, $claims);
    }

    /** فك base64url (مطابق لصيغة JWS — بلا حشوة). */
    private static function b64UrlDecode(string $encoded): ?string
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
