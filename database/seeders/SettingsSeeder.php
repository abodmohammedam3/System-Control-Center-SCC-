<?php

namespace Database\Seeders;

use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Services\SettingsRepository;
use Illuminate\Database\Seeder;

/**
 * القيم الافتراضية وفق القسم 11 من مواصفات البناء.
 */
class SettingsSeeder extends Seeder
{
    private array $defaults = [
        'heartbeat_interval_sec' => 300,
        'offline_after_missed' => 3,
        'default_grace_period_days' => 7,
        'support_session_default_min' => 60,
        'support_session_max_min' => 480,
        'support_approval_ttl_hours' => 24,
        // التفويض المسبق معطّل افتراضياً (مواصفات البناء §3) — يفعّل بقرار صريح عبر الإعدادات
        'support_preauthorization_enabled' => false,
        'expiry_alert_days' => [30, 14, 7, 1],
        'api_rate_limit_per_min' => 60,
        'clock_skew_sec' => 300,
        // عملة الفوترة الافتراضية (M5) — قابلة للضبط دون تعديل كود
        'billing_default_currency' => 'SAR',
        // قناة Connector (M6) — سياسة الاحتفاظ ومهلة الأوامر (خطة التنفيذ §4.10/§11)
        'heartbeats_retention_days' => 90,
        'connector_command_ttl_hours' => 168,
        // الإصدارات والتحديثات (M9) — مهلة رابط موافقة العميل على التحديث (§4.13)
        'update_approval_ttl_hours' => 72,
        // المراقبة والتنبيهات (M10) — نافذة «قريب الانتهاء» في لوحة التحكم
        // (مواصفات البناء §Dashboard: «تنتهي خلال 30 يوماً (قابلة للضبط)»)
        'dashboard_expiry_window_days' => 30,
        // مستلمو بريد التنبيهات — فارغ افتراضياً: تنبيه داخلي فقط حتى يقرر
        // مدير المنصة تفعيل البريد بقائمة مستلمين صريحة (SCC-ADR-025)
        'alert_email_recipients' => '',
    ];

    public function run(): void
    {
        foreach ($this->defaults as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], [
                'value' => $value,
                'scope' => 'global',
            ]);
        }

        SettingsRepository::flush();
    }
}
