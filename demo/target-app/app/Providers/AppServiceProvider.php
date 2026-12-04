<?php

namespace App\Providers;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;

/**
 * مزود خدمة التطبيق التجريبي — M11 (مواصفات البناء §10، نموذج database_per_tenant):
 * تسجيل اتصالات المستأجرين كاتصالات Laravel حقيقية من ملفات SQLite التجريبية
 * المعرّفة في config('scc-connector.tenancy.sqlite_tenant_files'). أي تطبيق حقيقي
 * يستبدل الملفات باتصالات MySQL/Postgres مسجلة بنفس الاسم — الحزمة تعرف أسماء
 * الاتصالات فقط ولا تفترض SQLite، و«إنشاء قاعدة مستقلة وتشغيل Migrations عليها»
 * يحدث عبر scc:tenancy:setup على كل اتصال.
 */
final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $files = (array) config('scc-connector.tenancy.sqlite_tenant_files', []);

        foreach ($files as $tenantKey => $relativePath) {
            $path = database_path((string) $relativePath);
            $directory = dirname($path);

            if (! is_dir($directory)) {
                mkdir($directory, 0775, true);
            }

            if (! is_file($path)) {
                touch($path);
            }

            $connection = 'tenant_'.(string) $tenantKey;

            Config::set("database.connections.{$connection}", [
                'driver' => 'sqlite',
                'database' => $path,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ]);
        }
    }

    public function boot(): void {}
}
