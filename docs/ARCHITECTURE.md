# SCC — المعمارية والتقنيات

## 1. النمط المعماري

**Modular Monolith** في v1 (خطة التنفيذ §3.2) — وليس Microservices. كل وحدة في مجلد/namespace مستقل مع طبقة Services/Actions، ومنطق الأعمال ممنوع في Controllers أو Blade أو JavaScript (قاعدة 0.1-6).

## 2. الوحدات

`app/Modules/`: IAM، Customers، Products، Installations، Deployments، Licensing، Subscriptions، Billing، Payments، Features، Devices، Monitoring، Support، Releases، Updates، Audit، Notifications، Settings.
إضافة إلى `app/Connector/` (Middleware المصادقة، مدقق التوقيع، Controllers، Resources) الخاصة بقناة Connector API.

> حزمة `packages/scc-connector-laravel/` وتطبيق `demo/target-app/` تُنشآن في المرحلة M6 وفق خطة التنفيذ §12.

## 3. فصل قنوات الاتصال (خطة التنفيذ §3.3)

| القناة | المصادقة | ملاحظات |
|---|---|---|
| Admin Web | جلسات ويب + CSRF لموظفي SCC | واجهة عربية RTL |
| Connector API | توقيع HMAC-SHA256 مستقل لكل تثبيت | مسار `/api/connector/v1` |

**ممنوع تمامًا:** استخدام جلسة مدير SCC لمصادقة Connector، أو استخدام اعتمادات Connector لدخول لوحة الإدارة.

## 4. مخطط الاتصال

```text
SCC Central Platform
  ├── Admin Web
  ├── Customers / Products / Installations
  ├── Licenses / Subscriptions / Billing / Payments
  ├── Devices / Support / Releases / Audit
  └── Connector API + Central DB
             │ HTTPS (Outbound from customer)
             ▼
       SCC Connector
             │
             ▼
       Customer Application
       Web / API / Android / iOS / Desktop
             │
             ▼
       Tenant DB: Shared or Separate
```

## 5. التقنيات المثبتة فعليًا (M0)

| الطبقة | الإصدار | ملاحظة |
|---|---|---|
| PHP | 8.4.14 | ثنائي static-php-cli في بيئة التطوير؛ حزم Debian 8.4 للإنتاج |
| Laravel | 13.45.0 | آخر إصدار رئيسي مدعوم (SCC-ADR-004) |
| Composer | 2.11.3 | — |
| PHPUnit | 12.5 | اختبارات على SQLite في الذاكرة |
| Pint | 1.27 | فحص PSR-12 في CI |
| DB محليًا | SQLite | تطوير واختبارات (SCC-ADR-005) |
| DB إنتاج مستهدف | MySQL 8 utf8mb4 | يُثبت التوافق قبل M12 |
| Node | 24.22.3 | بناء الأصول عند بدء واجهة M1 |

## 6. بنية المجلدات (M0)

```text
scc/
├── app/Modules/ (18 وحدة — كل وحدة تستقبل Models/Actions/Policies/Http عند مرحلتها)
├── app/Connector/
├── database/ (migrations, factories, seeders)
├── tests/ (Unit, Feature, Security, Integration, Isolation, E2E)
├── docs/ (SRS, ARCHITECTURE, ERD, DECISIONS, THREAT_MODEL, CONNECTOR_PROTOCOL, OPENAPI.yaml, RUNBOOK)
└── .github/workflows/ci.yml
```

## 7. قواعد عامة ملزمة

- الأوقات تُخزن UTC وتُعرض وفق المنطقة الزمنية المعتمدة (قاعدة 0.1-13) — `config/app.timezone = UTC` مثبتة باختبار.
- كل عملية حساسة تُسجل في Audit Log داخل نفس معاملة قاعدة البيانات (قاعدة 0.1-11).
- الصلاحيات وحالة الجهاز وعزل العملاء تُفرض في الخادم فقط (قاعدة 0.1-7).
- لا منفذ لتنفيذ SQL/Shell/PHP عام على أنظمة العملاء (قاعدة 0.1-8).
- استراتيجية قاعدة البيانات لكل تثبيت (shared / database_per_tenant) حقل وصفي يُفعَّل عمليًا في M11.
