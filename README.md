# System Control Center (SCC)

منصة ويب مركزية مستقلة لإدارة المنتجات البرمجية التي تطورها الشركة، وعملائها، ومكونات المنتجات، وتثبيتها، وتراخيصها، واشتراكاتها، وفواتيرها ومدفوعاتها، والأجهزة، ومراقبة الاتصال، والدعم الفني، والإصدارات والتحديثات.

SCC مستقل عن أنظمة العملاء — الاتصال دائمًا Outbound من نظام العميل إلى SCC عبر Connector.

## حالة المراحل (وفق خطة التنفيذ الشاملة M0–M12)

| المرحلة | النطاق | الحالة |
|---|---|---|
| M0 | فحص البيئة والتأسيس (هيكل المشروع، docs، CI) | تمت — بانتظار موافقة الرفع |
| M1 | IAM وRBAC وAudit وSettings | تمت — بانتظار موافقة الرفع |
| M2 | Customers / Products / Components / Features | تمت — بانتظار موافقة الرفع |
| M3 | Installations / Deployments / Credentials | تمت — بانتظار موافقة الرفع |
| M4 | Licensing / Subscriptions / Features (توقيع Ed25519، تحقق محلي، سماح 7 أيام، تجاوزات الميزات) | تمت — بانتظار موافقة الرفع |
| M5 | Billing / Invoices / Payments (خطط وأسعار، فواتير ببنودها، توزيع الدفعات، العكس الموثق، تقارير التحصيل) | تمت — بانتظار موافقة الرفع |
| M6 | Connector API / Signature / Heartbeat (HMAC وNonce وIdempotency، اكتشاف الانقطاع، حزمة scc-connector-laravel، Demo App) | تمت — بانتظار موافقة الرفع |
| M7 | Device Management (تسجيل وفحص وإلغاء وحظر، حدود max_devices، فلاتر وسجل عمليات) | تمت — بانتظار موافقة الرفع |
| M8 | Remote Support / Approval (طلب جلسة، رابط موافقة موقّع أحادي الاستخدام، تفويض مسبق معطّل افتراضياً، Scopes مغلقة، انتهاء تلقائي، أحداث الدعم، نقاط القناة §7.3) | تمت — بانتظار موافقة الرفع |
| M9 | Releases / Updates / Approval | لم تبدأ |
| M10 | Monitoring / Alerts / Dashboard | لم تبدأ |
| M11 | Tenant Isolation / Database Strategies | لم تبدأ |
| M12 | Security Hardening / Performance / Release | لم تبدأ |

## التقنيات

| الطبقة | الاختيار |
|---|---|
| Backend | PHP 8.2+ + Laravel 12.78 |
| قاعدة البيانات | SQLite للتطوير والاختبارات محليًا — MySQL 8 (utf8mb4) هدف الإنتاج |
| الاختبارات | PHPUnit 11 |
| جودة الكود | Pint (PSR-12) |
| الواجهة | Blade + Bootstrap 5 RTL عبر CDN (SCC-ADR-007 Accepted) |

## الإعداد المحلي

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan test
php artisan serve
```

## قواعد Git (قسم 13 من خطة التنفيذ)

- العمل على فرع `develop` فقط — لا عمل مباشر على `main`.
- لا Push أو Merge دون موافقة صريحة من المستخدم — fast-forward فقط، ممنوع `--force`.
- Commits صغيرة وواضحة، وربط كل مرحلة بمعرفات متطلباتها.

## فهرس التوثيق

| الملف | المحتوى |
|---|---|
| `docs/SRS.md` | خلاصة المتطلبات والنطاق والمصطلحات والقرارات المعتمدة |
| `docs/ARCHITECTURE.md` | المعمارية والتقنيات وبنية المجلدات وفصل القنوات |
| `docs/ERD.md` | مخزون كيانات نموذج البيانات وقواعد قاعدة البيانات |
| `docs/DECISIONS.md` | سجل قرارات ADR (منفذة ومعلقة) |
| `docs/THREAT_MODEL.md` | التهديدات والضوابط والحدود المعروفة |
| `docs/CONNECTOR_PROTOCOL.md` | بروتوكول الاتصال والمصادقة بين أنظمة العملاء وSCC |
| `docs/OPENAPI.yaml` | مواصفة OpenAPI لمسار `/api/connector/v1` |
| `docs/RUNBOOK.md` | دليل التشغيل والإعداد والنسخ الاحتياطي |
