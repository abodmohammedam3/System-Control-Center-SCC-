# SCC — المعمارية والتقنيات

## 1. النمط المعماري

**Modular Monolith** في v1 (خطة التنفيذ §3.2) — وليس Microservices. كل وحدة في مجلد/namespace مستقل مع طبقة Services/Actions، ومنطق الأعمال ممنوع في Controllers أو Blade أو JavaScript (قاعدة 0.1-6).

## 2. الوحدات

`app/Modules/`: IAM، Customers، Products، Installations، Deployments، Licensing، Subscriptions، Billing، Payments، Features، Devices، Monitoring، Support، Releases، Updates، Audit، Notifications، Settings.

وحدة Monitoring تحمل في M10: نماذج Heartbeat/ConnectionStatusHistory (قناة M6)، جدول التنبيهات `alerts` ومركزها (RaiseAlertAction، AlertController، صفحة التنبيهات)، وبناء مؤشرات لوحة التحكم (BuildDashboardMetricsAction — استعلامات مجمّعة مع Cache 60 ثانية). وحدة Notifications تبقى مكاناً للرسائل المستقبلية — البريد التشغيلي للتنبيهات في وحدة Monitoring (SCC-ADR-025).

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
| PHP | 8.2.32 | ثنائي static-php-cli في بيئة التطوير؛ حزم Debian 8.2 للإنتاج |
| Laravel | 12.78.0 | لتوافق بيئة العميل PHP 8.2 (SCC-ADR-028) |
| Composer | 2.11.3 | — |
| PHPUnit | 11.5 | اختبارات على SQLite في الذاكرة |
| Pint | 1.27 | فحص PSR-12 في CI |
| DB محليًا | SQLite | تطوير واختبارات (SCC-ADR-005) |
| DB إنتاج مستهدف | MySQL 8 utf8mb4 | يُثبت التوافق قبل M12 |
| Node | 24.22.3 | بناء الأصول عند بدء واجهة M1 |

## 6. بنية المجلدات (M1)

```text
scc/
├── app/Modules/
│   ├── IAM/        (M1 — مكتملة: Models, Actions, Services, Http, DTOs)
│   ├── Audit/      (M1 — مكتملة: Models, Services, Traits, Http)
│   ├── Settings/   (M1 — مكتملة: Models, Services, Http)
│   └── (15 وحدة أخرى تستقبل Models/Actions/Http عند مراحلها)
├── app/Connector/
├── app/Support/    (مساعدات عرض مشتركة مثل Display::datetime)
├── database/ (migrations, factories, seeders)
├── lang/ (ar, en)
├── tests/ (Unit, Feature, Security, Integration, Isolation, E2E)
├── docs/ (SRS, ARCHITECTURE, ERD, DECISIONS, THREAT_MODEL, CONNECTOR_PROTOCOL, OPENAPI.yaml, RUNBOOK)
└── .github/workflows/ci.yml
```

## 7. تدفق المصادقة الإداري (M1)

```text
POST /login (throttle:login, 10/دقيقة لكل بريد+IP)
  └─ AuthenticateUser (Action): تحقق كلمة المرور → قفل مؤقت بعد 5 فشل لمدة 15 دقيقة → Audit
      ├─ مستخدم بلا 2FA وغير محتاج → dashboard
      ├─ مستخدم بلا 2FA ومن دور حساس (platform_admin) → /2fa/setup إجباري
      └─ مستخدم مفعّل 2FA → /2fa/challenge (TOTP ±1 نافذة + منع إعادة الاستخدام + رموز استرداد أحادية)
وسائط كل طلب محمي: auth → user.active → iam.session → permission:module.action
```

## 8. إدارة الصلاحيات (M1)

- Deny by default عبر `PermissionRegistrar` (Gate::before): platform_admin يتجاوز كل الفحوص؛ أي ability مطابق لصلاحية مسجلة يُقيَّم على true/false حسب امتلاك المستخدم لها؛ ما عدا ذلك يسقط إلى Gates/Policies المستقبلية.
- أسماء الصلاحيات من جدول `permissions` مع Cache 60 ثانية.
- محاولات الرفض تُسجَّل Audit (auth.access.denied).

## 9. قواعد عامة ملزمة

- الأوقات تُخزن UTC وتُعرض وفق المنطقة الزمنية المعتمدة (قاعدة 0.1-13) — `config/app.timezone = UTC` مثبتة باختبار.
- كل عملية حساسة تُسجل في Audit Log داخل نفس معاملة قاعدة البيانات (قاعدة 0.1-11).
- الصلاحيات وحالة الجهاز وعزل العملاء تُفرض في الخادم فقط (قاعدة 0.1-7).
- لا منفذ لتنفيذ SQL/Shell/PHP عام على أنظمة العملاء (قاعدة 0.1-8).
- استراتيجية قاعدة البيانات لكل تثبيت (shared / database_per_tenant) حقل وصفي في SCC — التنفيذ العملي في التطبيق المستهدف عبر الحزمة (M11، SCC-ADR-026).

## 10. عزل العملاء في التطبيق المستهدف (M11 — SCC-ADR-026)

مواصفات البناء §10: «تُنفَّذ هذه المتطلبات في الحزمة المرجعية (Connector) وفي Demo App، أما SCC نفسه فتبقى بياناته إدارية» — لا جداول tenant_id داخل SCC إطلاقاً.

### الطبقات (packages/scc-connector-laravel/src/Tenancy)
- `TenantContext` — السياق الصريح (tenant_key + strategy + connection): بلا سياق نشط لا استعلام على نماذج العملاء (رفض بالاستثناء)، و`run()` يعيد الحالة السابقة (تداخل آمن)، و`runUnscoped()` باب هروب وحيد صريح يُسجل كل دخول له في Log warning (التسجيل الفعلي في Audit مسؤولية التطبيق المضيف).
- `TenantConnectionResolver` — آلية اختيار الاتصال حسب التثبيت من إعدادات الحزمة (`scc-connector.tenancy`): shared → الاتصال المشترك، database_per_tenant → خريطة `tenant_connections`؛ مفتاح غير معيّن يرفض فوراً (لا سقوط صامت على القاعدة المشتركة).
- `BelongsToTenant` + `TenantScope` — Global Scope إلزامي على كل Model خاص بعميل (قراءة/تحديث/حذف)، ومنع الإدخال بدون tenant مع ملء `tenant_id` آلياً من السياق ورفض التصريح بمستأجر آخر، واتصال مشتق من السياق في نموذج database_per_tenant — والعلاقات على النماذج المحمولة تمر بالنطاق ذاته.
- `TenantAwareJob` — لقطة السياق تُحمل في الحمولة المُسلسلة ذاتها (serialize → طابور → unserialize)؛ إرسال بلا سياق أو حمولة منزوعة اللقطة يرفضان — لا Job على مستأجر خاطئ.
- `TenantAwareExport` — تصدير واعٍ بالسياق: يُبنى تحت السياق ويكتب CSV على اتصال المستأجر ونطاقه عبر chunkById.

### الإثبات (بنود قبول M11)
- مصفوفة عزل كاملة في `tests/Isolation` — قراءة/كتابة/تعديل/حذف/علاقات/Jobs/Exports في النموذجين معاً (SCC-ADR-026 §5)، والإثبات الحي بأوامر Demo: `scc:tenancy:setup` / `scc:tenancy:shared` / `scc:tenancy:per-tenant` (RUNBOOK §12).
- في نموذج database_per_tenant: قاعدة SQLite مستقلة لكل مستأجر في Demo مع تشغيل Migrations عليها (AppServiceProvider يسجل الاتصالات من `sqlite_tenant_files`) — أي تطبيق حقيقي يستبدلها باتصالات MySQL/Postgres بنفس الأسماء.
