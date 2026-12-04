<?php

// إعدادات SCC العامة — القسم 11 من مواصفات البناء يعرّف القيم الافتراضية في جدول settings.
// هذا الملف يحمل تعريفات التحقق فقط (الأنواع والحدود) وسياسات IAM، لا قيم الإعدادات نفسها.

return [
    'iam' => [
        // الأدوار الحساسة المفروض عليها 2FA (خادمياً عبر EnsureTwoFactorSession)
        'force_2fa_roles' => ['platform_admin'],
        // سياسة القفل المؤقت بعد محاولات فاشلة
        'max_failed_logins' => 5,
        'lockout_minutes' => 15,
        'recovery_codes_count' => 8,
    ],

    // اعتمادات Connector (M3) — تدوير بتداخل قصير (خطة التنفيذ §4.8)
    'credentials' => [
        // فترة التداخل (ساعات) التي يبقى خلالها الاعتماد القديم صالحاً بعد التدوير
        'rotation_overlap_hours' => 48,
    ],

    'settings' => [
        // تعريفات مفاتيح الإعدادات المسموحة (القسم 11 من مواصفات البناء)
        'definitions' => [
            'heartbeat_interval_sec' => ['type' => 'integer', 'min' => 60, 'max' => 3600],
            'offline_after_missed' => ['type' => 'integer', 'min' => 1, 'max' => 60],
            'default_grace_period_days' => ['type' => 'integer', 'min' => 0, 'max' => 365],
            'support_session_default_min' => ['type' => 'integer', 'min' => 15, 'max' => 480],
            'support_session_max_min' => ['type' => 'integer', 'min' => 15, 'max' => 480],
            'support_approval_ttl_hours' => ['type' => 'integer', 'min' => 1, 'max' => 168],
            // التفويض المسبق لجلسات الدعم — معطّل افتراضياً (مواصفات البناء §3، M8)
            'support_preauthorization_enabled' => ['type' => 'boolean'],
            'expiry_alert_days' => ['type' => 'array'],
            'api_rate_limit_per_min' => ['type' => 'integer', 'min' => 1, 'max' => 10000],
            'clock_skew_sec' => ['type' => 'integer', 'min' => 30, 'max' => 3600],
            // عملة الفوترة الافتراضية للفواتير والمدفوعات الجديدة (M5، ADR-020)
            'billing_default_currency' => ['type' => 'string', 'max' => 3],
            // قناة Connector (M6): احتفاظ heartbeats ومهلة انتظار نتيجة الأمر
            'heartbeats_retention_days' => ['type' => 'integer', 'min' => 30, 'max' => 730],
            'connector_command_ttl_hours' => ['type' => 'integer', 'min' => 1, 'max' => 720],
            // الإصدارات والتحديثات (M9): مهلة صلاحية رابط موافقة العميل على التحديث
            'update_approval_ttl_hours' => ['type' => 'integer', 'min' => 1, 'max' => 720],
            // المراقبة والتنبيهات (M10): نافذة "قريب الانتهاء" في لوحة التحكم —
            // مواصفات البناء §Dashboard: «تنتهي خلال 30 يوماً (قابلة للضبط)»
            'dashboard_expiry_window_days' => ['type' => 'integer', 'min' => 1, 'max' => 365],
            // مستلمو بريد التنبيهات (M10) — نص مفصول بفواصل؛ فارغ = تنبيه داخلي فقط
            'alert_email_recipients' => ['type' => 'string', 'max' => 500],
        ],
    ],

    // المنطقة الزمنية الافتراضية للعرض (الأوقات تُخزَّن UTC دائماً)
    'display_timezone' => 'Asia/Riyadh',

    // النسخ الاحتياطي (M12 — SCC-ADR-027): خطة التنفيذ §11 و§M12 — نسخة يومية
    // لقاعدة SCC مع سياسة احتفاظ. الإزالة من قاعدة التشغيل للأرشيف المشفرة فقط.
    'backup' => [
        // قرص التخزين — في الإنتاج وجب فصل النسخ عن الخادم الأساسي (قرص S3/آخر عبر
        // تعريف disk جديد ثم تعيينه هنا، RUNBOOK §8)
        'disk' => 'local',
        // بادئة المسار تحت القرص
        'path' => 'backups',
        // سياسة الاحتفاظ: آخر 30 نسخة يومية (~شهر) — احذف الأقدم
        'keep' => 30,
        // جداول تشغيلية عابرة تُستثنى من النسخة: تُبنى من جديد عند الاستعادة
        // (migrate:fresh يعيد المخطط من Migrations ثم تُملأ بيانات النطاق حصراً)
        'exclude_tables' => [
            'cache',
            'cache_locks',
            'sessions',
            'jobs',
            'job_batches',
            'job_locks',
            'failed_jobs',
            'migrations',
        ],
        // بادئة أرشيف audit المشفر (scc:audit:archive)
        'audit_archive_path' => 'backups/audit-archives',
    ],

    // الاحتفاظ بسجل التدقيق (M12 — SCC-ADR-027): الأقدم من هذه المدة يُؤرشف
    // مشفراً ثم يُزال من قاعدة التشغيل (RUNBOOK §5 — القرار المؤجل من M1)
    'audit' => [
        'retention_years' => 5,
    ],
];
