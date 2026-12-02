# SCC — دليل التشغيل (RUNBOOK)

> يُحدَّث مع كل مرحلة. القسم المالي/الاستعادة يكتمل في M12 وفق خطة التنفيذ §11.

## 1. الإعداد المحلي (بيئة التطوير الحالية)

بيئة التطوير: Debian 13 بلا root — PHP 8.4.14 ثنائي ثابت في `scripts/bin/php` خارج المستودع، وComposer PHAR في `scripts/composer.phar` خارج المستودع. لا أسرار في المستودع.

```bash
# داخل مجلد المستودع
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan test
php artisan serve   # http://localhost:8000
```

ملاحظة بيئة التطوير: استبدل `php` بالمسار الفعلي للثنائي إن لم يكن على PATH.

## 2. الإنتاج المستهدف (يُكتمل قبل M12)

- PHP 8.4 (حزم Debian الرسمية) + Laravel 13.45.
- MySQL 8 (utf8mb4) — يُثبت توافق Migrations قبل M12 (SCC-ADR-005).
- Queue Worker (database driver افتراضيًا) + Laravel Scheduler:
  - كل دقيقة: اكتشاف Offline (M6).
  - يوميًا: فحص انتهاء التراخيص والاشتراكات + تنبيهات قرب الانتهاء (M4).
  - تنظيف Nonces/Idempotency وHeartbeats وفق سياسة الاحتفاظ (M6+).
- HTTPS/TLS إلزامي + HSTS.

## 3. الاختبارات والفحوص

```bash
php artisan test          # PHPUnit 12 — SQLite في الذاكرة
vendor/bin/pint --test    # فحص PSR-12
```

CI: `.github/workflows/ci.yml` يشغّل الاختبارات وPint على كل push/pull request نحو develop/main.

## 4. النسخ الاحتياطي والاستعادة (مسودة — تنفيذ كامل في M12)

- نسخة يومية لقاعدة SCC + نسخ مشفرة منفصلة لمفاتيح التوقيع.
- فصل النسخ عن الخادم الأساسي + سياسة احتفاظ معلنة.
- **اختبار استعادة دوري** — النسخة الاحتياطية غير المختبرة ليست ضمانًا للاستعادة (خطة التنفيذ §11).

## 5. استجابة الحوادث (Placeholder — يكتمل في M12)

- تُوثق خطوات التعامل مع: انقطاع Connector العام، اشتباه تسريب اعتماد (إلغاء + تدوير)، ثغرة أمنية مرتفعة، فقدان بيانات.
