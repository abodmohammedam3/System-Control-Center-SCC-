<?php

namespace App\Modules\Updates\Services;

use App\Modules\Settings\Services\SettingsRepository;
use App\Modules\Updates\Models\UpdateApproval;
use Illuminate\Support\Facades\URL;

/**
 * بناء روابط الموافقة على التحديث الموقعة أحادية الاستخدام — M9 (خطة التنفيذ
 * §1.3/§4.13؛ مواصفات البناء §10): نفس نمط M8 حرفياً — رابط موقّع (Laravel
 * Signed URL) + رمز عشوائي خام يُخزَّن Hash حصراً. التوقيع يغطي المسار
 * والمعرفات والرمز وانتهاء الصلاحية معاً — تزوير أي جزء يرفض (تهديد §10:
 * تزوير رابط الموافقة). الصلاحية من إعداد update_approval_ttl_hours.
 */
final class UpdateApprovalLinks
{
    /** طول الرمز الخام — 24 بايت عشوائي = 48 حرف hex (احتمال التخمين عملياً معدوم). */
    public const TOKEN_BYTES = 24;

    public static function approvalTtlHours(): int
    {
        return max(1, (int) SettingsRepository::get('update_approval_ttl_hours', 72));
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

    /** رابط العرض (GET) الموقّع — العميل يفتحه ويقرأ تفاصيل التحديث ثم يقرر. */
    public static function showUrl(UpdateApproval $approval, string $rawToken, ?\DateTimeInterface $expiresAt = null): string
    {
        return URL::temporarySignedRoute(
            'updates.approval.show',
            $expiresAt ?? now()->addHours(self::approvalTtlHours()),
            ['approval' => $approval->getKey(), 'token' => $rawToken],
        );
    }

    /** رابط القرار (POST) الموقّع — يولَّد من صفحة الموافقة ضمن صلاحية الرابط نفسها. */
    public static function decideUrl(UpdateApproval $approval, string $rawToken, ?\DateTimeInterface $expiresAt = null): string
    {
        return URL::temporarySignedRoute(
            'updates.approval.decide',
            $expiresAt ?? now()->addHours(self::approvalTtlHours()),
            ['approval' => $approval->getKey(), 'token' => $rawToken],
        );
    }
}
