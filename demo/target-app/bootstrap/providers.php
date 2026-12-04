<?php

// مزودو الخدمة للتطبيق التجريبي — حزمة SCC Connector تُكتشف تلقائياً عبر
// extra.laravel.providers في composer.json الخاصة بها، ومزود التطبيق يسجل
// اتصالات المستأجرين (M11 — مواصفات البناء §10).
return [
    App\Providers\AppServiceProvider::class,
];
