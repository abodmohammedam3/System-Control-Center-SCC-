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
];
