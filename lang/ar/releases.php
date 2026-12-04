<?php

/** مترجم وحدة الإصدارات — M9 (خطة التنفيذ §4.13/§8-M9). */

return [
    'nav' => [
        'releases' => 'الإصدارات',
    ],
    'title' => 'الإصدارات',
    'subtitle' => 'تسجيل إصدارات المكونات وتوزيعها على التثبيتات',
    'nav_updates' => 'التحديثات والموافقات',

    'create' => 'تسجيل إصدار',
    'edit' => 'تعديل الإصدار',
    'publish' => 'نشر الإصدار',
    'withdraw' => 'سحب الإصدار',
    'save' => 'حفظ',

    'release_created' => 'تم تسجيل الإصدار كمسودة — انشره ليظهر للتحديثات.',
    'release_updated' => 'تم تعديل الإصدار.',
    'release_published' => 'تم نشر الإصدار — أصبح متاحاً للتثبيتات ذات الإصدار الأقدم.',
    'release_withdrawn' => 'تم سحب الإصدار — أُلغيت كل موافقاته المعلقة.',

    'fields' => [
        'product' => 'المنتج',
        'component' => 'المكون',
        'version' => 'الإصدار (صيغة دلالية MAJOR.MINOR.PATCH)',
        'channel' => 'القناة',
        'notes' => 'ملاحظات الإصدار',
        'status' => 'الحالة',
        'is_mandatory' => 'إلزامي',
        'mandatory_after' => 'الإلزامية بعد (موعد نهائي)',
        'download_url' => 'رابط التنزيل (بيانات وصفية — لا دفع ملفات من SCC)',
        'checksum_sha256' => 'بصمة SHA-256 (إلزامية مع رابط التنزيل)',
        'released_at' => 'تاريخ النشر',
        'created_by' => 'سجّله',
    ],

    'channel_stable' => 'مستقرة',
    'channel_beta' => 'تجريبية',

    'status_draft' => 'مسودة',
    'status_released' => 'منشور',
    'status_withdrawn' => 'مسحوب',

    'filters' => [
        'status' => 'الحالة',
        'channel' => 'القناة',
        'product' => 'المنتج',
        'all' => 'الكل',
        'apply' => 'تصفية',
    ],

    'distribution' => 'لوحة توزيع الإصدار على التثبيتات',
    'no_deployments' => 'لا عمليات نشر لنشر هذا المكون بعد.',
    'reports' => 'تقارير التنفيذ لهذا الإصدار',
    'no_reports' => 'لا تقارير تنفيذ بعد.',
    'approvals_count' => 'الموافقات',

    // رسائل التحقق الخادمية
    'product_not_active' => 'الإصدارات للمنتجات النشطة حصراً.',
    'component_not_in_product' => 'المكون المحدد لا يتبع المنتج المحدد.',
    'component_not_active' => 'الإصدارات للمكونات النشطة حصراً.',
    'invalid_channel' => 'القناة من القائمة المغلقة: stable أو beta.',
    'invalid_version' => 'صيغة الإصدار يجب أن تكون دلالية: MAJOR.MINOR.PATCH مع لاحقة تمهيدية اختيارية (مثل 1.2.0 أو 1.2.0-rc.1).',
    'version_exists' => 'يوجد إصدار بنفس الرقم لنفس المكون.',
    'checksum_required_with_download' => 'بصمة SHA-256 إلزامية عند وجود رابط تنزيل (بند M9: checksum إذا توزعت ملفات).',
    'invalid_checksum' => 'البصمة يجب أن تكون 64 حرفاً سداسياً عشرياً.',
    'mandatory_after_requires_mandatory' => 'لا يمكن تعيين موعد إلزامية دون تعليم الإصدار إلزامياً.',
    'withdrawn_immutable' => 'الإصدار المسحوب نهائي ولا يُعدل.',
    'transition_rejected' => 'انتقال الحالة من :from إلى :to غير مسجل في آلة الحالة.',
    'reason_required' => 'السبب إلزامي لسحب الإصدار.',
    'withdrawn_cancel_reason' => 'الإصدار المسحوب — إلغاء تلقائي للموافقات المعلقة.',
];
