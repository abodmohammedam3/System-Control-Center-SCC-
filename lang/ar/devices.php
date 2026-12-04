<?php

// ترجمة وحدة إدارة الأجهزة — مرحلة M7 (خطة التنفيذ §4.11/§8-M7).
return [
    'nav' => [
        'devices' => 'الأجهزة',
    ],

    'title' => 'إدارة الأجهزة',
    'subtitle' => 'أجهزة التثبيتات — تسجيل عبر Connector، فحص خادمي، وإلغاء تسجيل وحظر/فك حظر بسبب إلزامي.',

    // بطاقات الحالات
    'status_active' => 'نشط',
    'status_unregistered' => 'ملغى التسجيل',
    'status_blocked' => 'محظور',

    // الفلاتر
    'filter_type' => 'النوع',
    'filter_status' => 'الحالة',
    'filter_app_version' => 'إصدار التطبيق',
    'filter_last_seen' => 'آخر اتصال',
    'filter_installation' => 'UID التثبيت',
    'filter_all_types' => 'كل الأنواع',
    'filter_apply' => 'تطبيق',
    'last_seen_1' => 'خلال 24 ساعة',
    'last_seen_7' => 'خلال 7 أيام',
    'last_seen_30' => 'خلال 30 يوماً',
    'last_seen_stale' => 'أكثر من 30 يوماً',

    // أعمدة القائمة
    'device_uid' => 'معرف الجهاز',
    'type' => 'النوع',
    'os' => 'نظام التشغيل',
    'app_version' => 'إصدار التطبيق',
    'app_user_ref' => 'مرجع المستخدم',
    'status' => 'الحالة',
    'first_seen' => 'أول ظهور',
    'last_seen' => 'آخر اتصال',
    'installation' => 'التثبيت',
    'customer' => 'العميل',
    'product' => 'المنتج',
    'actions' => 'إجراءات',
    'none' => 'لا توجد أجهزة مطابقة.',

    // صفحة التفصيل
    'details_title' => 'تفاصيل الجهاز',
    'block_reason' => 'سبب الحظر',
    'blocked_at' => 'وقت الحظر',
    'max_devices' => 'حد الأجهزة (max_devices)',
    'active_devices' => 'الأجهزة النشطة للتثبيت',
    'operations_log' => 'سجل العمليات (Audit)',
    'no_operations' => 'لا توجد عمليات مسجلة بعد.',
    'operations_action' => 'العملية',
    'operations_actor' => 'المُنفّذ',
    'operations_when' => 'الوقت',
    'operations_context' => 'السياق',
    'actor_user' => 'مستخدم',
    'actor_connector' => 'قناة Connector',
    'actor_system' => 'النظام',

    // الأفعال
    'block' => 'حظر الجهاز',
    'unblock' => 'فك الحظر',
    'unregister' => 'إلغاء التسجيل',
    'reason' => 'السبب',
    'note' => 'ملاحظة (اختيارية)',
    'reason_required_hint' => 'السبب إلزامي ويُسجَّل في Audit.',
    'unregister_note_hint' => 'إلغاء التسجيل لا يمسح بيانات الجهاز؛ إعادة التسجيل ممكنة ما لم تُتجاوز الحدود.',

    // رسائل النجاح
    'blocked' => 'تم حظر الجهاز خادمياً.',
    'unblocked' => 'تم فك حظر الجهاز.',
    'unregistered' => 'تم إلغاء تسجيل الجهاز.',

    // أخطاء آلة الحالة
    'invalid_transition' => 'انتقال حالة الجهاز من ":from" إلى ":to" غير مدرج في آلة الحالة.',
    'unregister_not_allowed' => 'لا يمكن إلغاء تسجيل جهاز بحالة ":from" — الجهاز المحظور يتطلب فك الحظر أولاً.',

    // أنواع الأجهزة
    'type_android' => 'Android',
    'type_ios' => 'iOS',
    'type_windows' => 'Windows',
    'type_macos' => 'macOS',
    'type_linux' => 'Linux',
    'type_web' => 'Web',
];
