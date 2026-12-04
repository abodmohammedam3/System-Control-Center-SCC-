<?php

namespace App\Modules\Support\Services;

use App\Modules\Settings\Services\SettingsRepository;
use App\Modules\Support\Models\SupportSession;
use Illuminate\Support\Facades\URL;

/**
 * بناء روابط الموافقة الموقعة أحادية الاستخدام — M8 (خطة التنفيذ §4.12؛ مواصفات البناء §10):
 * رابط موقّع (Laravel Signed URL) + رمز عشوائي خام يُخزَّن Hash حصراً.
 * التوقيع يغطي المسار والمعرفات والرمز وانتهاء الصلاحية معاً — تزوير أي جزء يرفض
 * (تهديد §10: تزوير رابط الموافقة). الصلاحية نفسها من إعداد support_approval_ttl_hours.
 */
final class SupportApprovalLinks
{
    /** طول الرمز الخام — 24 بايت عشوائي = 48 حرف hex (احتمال التخمين عملياً معدوم). */
    public const TOKEN_BYTES = 24;

    public static function approvalTtlHours(): int
    {
        return max(1, (int) SettingsRepository::get('support_approval_ttl_hours', 24));
    }

    /** إنشاء رمز خام جديد — يعاد مرة واحدة فقط، والـ Hash يخزن في قاعدة البيانات. */
    public static function generateRawToken(): string
    {
        return bin2hex(random_bytes(self::TOKEN_BYTES));
    }

    public static function hash(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    /** رابط العرض (GET) الموقّع — العميل يفتحه ويقرأ تفاصيل الجلسة ثم يقرر. */
    public static function showUrl(SupportSession $session, string $rawToken, ?\DateTimeInterface $expiresAt = null): string
    {
        return URL::temporarySignedRoute(
            'support.approval.show',
            $expiresAt ?? now()->addHours(self::approvalTtlHours()),
            ['session' => $session->getKey(), 'token' => $rawToken],
        );
    }

    /** رابط القرار (POST) الموقّع — يولَّد من صفحة الموافقة ضمن صلاحية الرابط نفسها. */
    public static function decideUrl(SupportSession $session, string $rawToken, ?\DateTimeInterface $expiresAt = null): string
    {
        return URL::temporarySignedRoute(
            'support.approval.decide',
            $expiresAt ?? now()->addHours(self::approvalTtlHours()),
            ['session' => $session->getKey(), 'token' => $rawToken],
        );
    }
}
