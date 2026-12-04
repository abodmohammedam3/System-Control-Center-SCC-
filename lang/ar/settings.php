<?php

// ترجمات وحدة الإعدادات — العربية
return [
    'title' => 'إعدادات النظام',
    'save' => 'حفظ الإعدادات',
    'updated' => 'تم حفظ الإعدادات.',
    'unknown_key' => 'مفتاح غير معروف: :key',
    'must_be_boolean' => ':key يجب أن يكون قيمة تفعيل/تعطيل صالحة.',
    'must_be_integer' => 'القيمة يجب أن تكون رقماً صحيحاً: :key',
    'must_be_array' => 'القيمة يجب أن تكون قائمة: :key',
    'must_be_numeric_array' => 'القائمة يجب أن تحتوي أرقاماً فقط: :key',
    'out_of_range' => 'القيمة خارج النطاق المسموح (:min – :max): :key',
    'string_too_long' => 'النص يتجاوز الحد الأقصى (:max): :key',
    'keys' => [
        'heartbeat_interval_sec' => 'فاصل نبضة القلب (ثانية)',
        'offline_after_missed' => 'عدد الفواصل قبل اعتبار النظام Offline',
        'default_grace_period_days' => 'فترة السماح الافتراضية (أيام)',
        'support_session_default_min' => 'مدة جلسة الدعم الافتراضية (دقيقة)',
        'support_session_max_min' => 'الحد الأقصى لجلسة الدعم (دقيقة)',
        'support_preauthorization_enabled' => 'التفويض المسبق لجلسات الدعم (تفعيل/تعطيل — معطّل افتراضياً)',
        'support_approval_ttl_hours' => 'صلاحية رابط موافقة الدعم (ساعة)',
        'expiry_alert_days' => 'أيام التنبيه قبل انتهاء التراخيص',
        'api_rate_limit_per_min' => 'حد معدل الطلبات لكل دقيقة',
        'clock_skew_sec' => 'فارق الساعة المسموح (ثانية)',
        'billing_default_currency' => 'عملة الفوترة الافتراضية',
        'heartbeats_retention_days' => 'مدة الاحتفاظ بالنبضات (يوم)',
        'connector_command_ttl_hours' => 'مهلة انتظار نتيجة أمر Connector (ساعة)',
        'update_approval_ttl_hours' => 'صلاحية رابط موافقة التحديث (ساعة)',
        'dashboard_expiry_window_days' => 'نافذة «قريب الانتهاء» في لوحة التحكم (يوم)',
        'alert_email_recipients' => 'مستلمو بريد التنبيهات (قائمة مفصولة بفواصل)',
    ],
    'note' => 'الأوقات تُخزَّن UTC. القيم الافتراضية وفق القسم 11 من مواصفات البناء.',
];
