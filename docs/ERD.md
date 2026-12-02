# SCC — نموذج البيانات (ERD)

> **الحالة في M1:** جداول الهوية والتدقيق والإعدادات منشأة فعليًا وتحت اختبارات. الجداول الوظيفية الأخرى لا تُنشأ إلا في مراحلها (ممنوع صراحة — خطة التنفيذ §14)، ويُحدَّث هذا الملف مع كل دفعة migrations.

## 0. الجداول المنشأة فعليًا (M1)

### users (معدّل)
- أعمدة M1 المضافة: `status` (active/disabled، مفهرس)، `last_login_at`، `failed_login_count`، `locked_until`، `two_factor_secret` (encrypted at rest)، `two_factor_enabled_at`، `two_factor_recovery_codes` (encrypted:array — hashes فقط)، `last_totp_step` (حماية إعادة استخدام TOTP)، `timezone`.
- المفتاح الأساسي bigint تدريجي — كيان داخلي (SCC-ADR-014).
- معرّف خارجي: البريد الإلكتروني فريد.

### roles / permissions / جداول الربط
- `roles(id, name unique, title, description)` — الأدوار الخمسة تُبذر بالـ Seeder.
- `permissions(id, name unique بصيغة module.action, title, module مفهرس)`.
- `permission_role(permission_id, role_id)` — مفتاح مركّب.
- `role_user(role_id, user_id)` — مفتاح مركّب.
- `permission_user(permission_id, user_id)` — صلاحيات مباشرة، مفتاح مركّب.

### audit_logs — Append-only
- `id`, `occurred_at` (مفهرس), `actor_type` (user/system/connector/support_agent — مفهرس), `actor_id` (nullable، مفهرس), `support_session_id` (nullable، مفهرس — يُستخدم من M8), `action` (مفهرس), `entity_type`/`entity_id` (نصي حتى 100 ليدعم ULID لاحقًا), `old_values`/`new_values`/`context` (JSON), `ip`, `user_agent`.
- بلا `created_at/updated_at` — الطابع الزمني `occurred_at` يُضبط صراحةً عند الإلحاق.
- النموذج يرمي استثناء عند أي update/delete؛ ولا توجد مسارات HTTP تعديل. حماية مستوى DB للإنتاج موثقة في RUNBOOK.

### settings
- `key` (مفتاح أساسي نصي), `value` (JSON), `scope` (global), `updated_by` (FK users, nullable), timestamps.
- المفاتيح المسموحة وحدودها في `config/scc.php` — القيم الافتراضية تُبذر وفق القسم 11 من مواصفات البناء.

## 1. مخزون الكيانات حسب المجال (خطة التنفيذ §5)

| المجال | الجداول |
|---|---|
| الهوية (M1) | `users`, `roles`, `permissions`, جداول الربط, أحداث الدخول والأمان |
| العملاء والمنتجات (M2) | `customers`, `customer_contacts`, `customer_users`, `products`, `product_components`, `product_features`, `releases` |
| التثبيتات والنشر (M3) | `installations`, `installation_credentials`, `deployments`, `deployment_release_history` |
| الترخيص والاشتراك (M4) | `licenses`, `license_events`, `subscriptions`, `subscription_events`, `installation_features`, بيانات مفاتيح التوقيع |
| المالية (M5) | `service_plans`, `invoices`, `invoice_items`, `payments`, `payment_allocations`, `credit_notes/refunds`, `currencies`, `exchange_rates`, `financial_events` |
| الأجهزة والمراقبة (M6/M7/M10) | `devices`, `heartbeats`, `connection_status_history`, `alerts` |
| الدعم والتحديث (M8/M9) | `support_sessions`, `support_authorizations`, `support_approval_tokens`, `support_events`, `connector_commands`, `update_approvals`, `update_reports` |
| التدقيق والإعدادات (M1+) | `audit_logs`, `settings`, `api_nonces`, `idempotency_records` |

## 2. علاقات مبدئية أساسية

- Customer 1—N Installation؛ Product 1—N Installation؛ Installation 1—1 License فعّال؛ Installation 1—N Deployment؛ Installation 1—N Device؛ License 1—N LicenseEvent؛ Invoice 1—N InvoiceItem؛ Payment 1—N PaymentAllocation.

## 3. قواعد قاعدة البيانات (خطة التنفيذ §5.8 — ملزمة في كل migrations)

1. ULID/UUID للمعرفات المعروضة خارجيًا.
2. Foreign Keys وIndexes مناسبة.
3. DECIMAL للأموال — ممنوع float.
4. UTC للتواريخ.
5. لا تستخدم JSON بديلاً عن العلاقات الأساسية (JSON مسموح لـ snapshots محدودة مثل features snapshot داخل الترخيص).
6. لا تضف `tenant_id` إلى جداول SCC الإدارية دون سبب — عزل Tenant يخص بيانات النظام المستهدف.
7. لا تخزن بيانات اتصال قواعد العملاء إلا عند ضرورة مثبتة، ولا تُنفذ استعلامات SCC عليها.
8. قابلية تعدد المزودين دون فرض عمود عشوائي على كل جدول — يوثق مسار التوسع في ADR مستقبلية.

## 4. قيود سلامة معلومة مسبقًا (تُنفذ في مراحلها)

- لا تثبيت لعميل أو منتج غير نشط (M3).
- فريد على `(installation_id, device_uid)` في الأجهزة (M7).
- ترخيص `active` واحد فقط لكل تثبيت — قيد تحقق في الخدمة + فهرس مساعد (M4).
- رقم فاتورة فريد ضمن نطاقه (M5).
- `audit_logs` بلا واجهات تعديل أو حذف، وصلاحيات DB الإنتاجية تمنع UPDATE/DELETE عليها (M1).
