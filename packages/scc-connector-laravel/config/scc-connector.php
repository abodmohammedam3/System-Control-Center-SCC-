<?php

// إعدادات SCC Connector — انشرها بالأمر: php artisan vendor:publish --tag=scc-connector-config
// يفضل تعبئة القيم من .env: SCC_BASE_URL / SCC_KEY_ID / SCC_SECRET
return [
    // عنوان SCC الجذر — المسارات تُبنى على /api/connector/v1
    'base_url' => env('SCC_BASE_URL', 'https://scc.example.com'),
    // معرف اعتماد التثبيت (X-SCC-Key-Id) — يُعرض مرة واحدة عند الإنشاء في SCC
    'key_id' => env('SCC_KEY_ID', ''),
    // سر الاعتماد (HMAC) — السر لا يُعرض ثانية بعد الإنشاء/التدوير؛ لا تسجله
    'secret' => env('SCC_SECRET', ''),
    // مهلة الطلب بالثواني
    'timeout' => env('SCC_TIMEOUT', 10),
    // تحقق TLS — لا تعطله في الإنتاج إلا لسبب موثق
    'verify' => env('SCC_VERIFY_TLS', true),

    // عزل العملاء في التطبيق المستهدف — مواصفات البناء §10 (خطة التنفيذ §8-M11):
    // «لا يُنفَّذ أي استعلام بدون سياق عميل محدد في Demo App؛ Queue Jobs تحمل سياق
    // العميل صراحة؛ وتوثَّق الاستراتيجية في إعدادات كل تثبيت». SCC ذاته إداري فقط.
    'tenancy' => [
        // استراتيجية التثبيت الافتراضية — البيان الوصفي المطابق installations.db_strategy في SCC
        'strategy' => env('SCC_DB_STRATEGY', 'shared_database'),
        // اتصال القاعدة المشتركة (نموذج shared_database) — فارغ = اتصال Laravel الافتراضي
        'shared_connection' => env('SCC_DB_SHARED_CONNECTION', ''),
        // خريطة الاتصال لكل مستأجر (نموذج database_per_tenant) — مفتاح غير معيّن يرفض بلا سقوط صامت
        'tenant_connections' => [
            // 'tenant-key' => 'اسم اتصال Laravel مسجل في التطبيق المضيف',
        ],
    ],
];
