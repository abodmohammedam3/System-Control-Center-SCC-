<?php

namespace App\Modules\Licensing\Services;

/**
 * نتيجة قرار الترخيص المحلي (خطة التنفيذ §4.5، مواصفات البناء §7.5):
 * القرار المحلي يعتمد على محتوى الرمز الموقّع + الوقت الحالي حصرًا —
 * بلا شبكة وبلا قاعدة بيانات، وهو شرط قبول M4:
 * «تحقق محلي من ترخيص موقّع أثناء انقطاع الشبكة ضمن فترة السماح».
 */
final class LicenseDecision
{
    public const VALID = 'active';

    public const GRACE = 'grace';

    public const EXPIRED = 'expired';

    public const SUSPENDED = 'suspended';

    public const REVOKED = 'revoked';

    public const PENDING_START = 'pending_start';

    public const UNACTIVATED = 'unactivated';

    public const INVALID_SIGNATURE = 'invalid_signature';

    public const MALFORMED = 'malformed';

    public const WRONG_INSTALLATION = 'wrong_installation';

    /**
     * @param  array<string, mixed>  $claims
     * @param  list<string>  $warnings
     */
    public function __construct(
        public readonly bool $signatureValid,
        public readonly string $decision,
        public readonly array $claims = [],
        public readonly array $warnings = [],
    ) {}

    /** الرمز صالح توقيعًا وقراره يسمح بالتشغيل الكامل (active). */
    public function isOperational(): bool
    {
        return $this->signatureValid
            && in_array($this->decision, [self::VALID, self::GRACE], true);
    }

    /** صالح توقيعًا مع تحذير — تشغيل مستمر ضمن فترة السماح (خطة التنفيذ §4.5). */
    public function isGrace(): bool
    {
        return $this->signatureValid && $this->decision === self::GRACE;
    }

    /** رُفض الرمز لأي سبب (توقيع/ربط/انتهاء نهائي/حالة إدارية). */
    public function isRejected(): bool
    {
        return ! $this->isOperational();
    }
}
