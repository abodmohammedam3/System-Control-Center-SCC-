<?php

// إعدادات SCC Connector في التطبيق التجريبي — نفس البنية المنشورة من الحزمة
// (vendor:publish --tag=scc-connector-config) مع قسم tenancy المعياري لـ Demo
// (M11): استراتيجية التثبيت بيان وصفي، وخريطة اتصال المستأجرين لنموذج
// database_per_tenant، وملفات SQLite التجريبية المسجلة في AppServiceProvider.
return [
    'base_url' => env('SCC_BASE_URL', 'https://scc.example.com'),
    'key_id' => env('SCC_KEY_ID', ''),
    'secret' => env('SCC_SECRET', ''),
    'timeout' => env('SCC_TIMEOUT', 10),
    'verify' => env('SCC_VERIFY_TLS', true),

    // عزل العملاء — مواصفات البناء §10: «لا يُنفَّذ أي استعلام بدون سياق عميل
    // محدد في Demo App؛ Queue Jobs تحمل سياق العميل صراحة».
    'tenancy' => [
        // استراتيجية هذا التثبيت: shared_database | database_per_tenant
        // (البيان الوصفي المطابق installations.db_strategy في SCC)
        'strategy' => env('SCC_DB_STRATEGY', 'shared_database'),
        'shared_connection' => env('SCC_DB_SHARED_CONNECTION', ''),

        // خريطة مستأجر → اتصال Laravel مسجل (نموذج database_per_tenant).
        'tenant_connections' => [
            'alpha' => 'tenant_alpha',
            'beta' => 'tenant_beta',
        ],

        // Demo فقط: ملفات SQLite لكل مستأجر — يسجلها AppServiceProvider كاتصالات
        // حقيقية عند الإقلاع (أي تطبيق حقيقي يستبدلها باتصالات MySQL/Postgres).
        'sqlite_tenant_files' => [
            'alpha' => 'tenants/alpha.sqlite',
            'beta' => 'tenants/beta.sqlite',
        ],
    ],
];
