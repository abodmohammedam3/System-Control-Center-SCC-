# SCC — نموذج البيانات (ERD)

> **الحالة في M5:** جداول الهوية والتدقيق والإعدادات (M1)، العملاء والمنتجات والمكونات والميزات (M2)، التثبيتات والاعتمادات وعمليات النشر (M3)، التراخيص والاشتراكات والميزات (M4)، والوحدة المالية (M5) منشأة فعليًا وتحت اختبارات. الجداول الوظيفية الأخرى لا تُنشأ إلا في مراحلها (ممنوع صراحة — خطة التنفيذ §14)، ويُحدَّث هذا الملف مع كل دفعة migrations.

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

## 0.م2 الجداول المنشأة فعليًا في M2

### customers
- `id` ULID (مفتاح أساسي، SCC-ADR-014), `name` (150), `legal_name` (200, nullable), `contact_name` (150, nullable), `email` (150, nullable), `phone` (50, nullable), `country` (100, nullable), `status` (active/disabled/archived — مفهرس، الافتراضي active), `notes` (نص, nullable), `timestamps` + `softDeletes`.
- آلة الحالة (SCC-ADR-016): `active → disabled/archived`، `disabled → active/archived`، و`archived` نهائي. الانتقالات فقط عبر `SetCustomerStatusAction` مع سبب إلزامي يُسجل في Audit، وأي انتقال غير مسجل يُرفض ويُسجل (`customers.status_rejected`).
- لا مسار حذف HTTP إطلاقًا؛ SoftDeletes شبكة أمان فقط.

### customer_contacts
- `id` ULID, `customer_id` (FK customers, cascade), `type` (legal/commercial/other — مفهرس), `name` (150), `title` (150, nullable), `email`/`phone` (nullable), `notes`, `timestamps` + `softDeletes`.
- جهات الاتصال القانونية والتجارية المتعددة (خطة التنفيذ §4.2)؛ الحذف Soft Delete مع سبب إلزامي ويُسجل في Audit.

### products
- `id` ULID, `code` (50, **فريد**)، `name` (150), `description` (نص, nullable), `current_version` (50, nullable), `status` (draft/active/retired — مفهرس، الافتراضي draft), `timestamps` + `softDeletes`.
- آلة الحالة (SCC-ADR-016): `draft → active/retired`، `active → retired`، و`retired` نهائي عبر `SetProductStatusAction`.
- تعديل `code` مسموح على المسودة فقط؛ المنتج النشط/المتقاعد كوده ثابت (يُفرض في `UpdateProductAction`).

### product_components
- `id` ULID, `product_id` (FK products, cascade), `name` (150), `type` (backend_api/web/android/ios/desktop/flutter — مفهرس), `is_required` (bool, الافتراضي true), `current_version` (nullable), `status` (draft/active/retired — مفهرس), `timestamps` + `softDeletes`.
- نفس آلة حالة المنتج عبر `SetProductComponentStatusAction`؛ الابتدائي دائمًا draft.

### product_features
- `id` ULID, `product_id` (FK products, cascade), `key` (100) — **فريد داخل المنتج** عبر فهرس مركّب `(product_id, key)`, `name` (150), `description` (nullable), `default_enabled` (bool, الافتراضي false), `timestamps` + `softDeletes`.
- مفتاح الميزة ثابت بعد الإنشاء (خطة التنفيذ §4.3) — التعديل بعد الإنشاء مرفوض خادميًا، والصيغة `[a-z0-9][a-z0-9_.-]*`.
- بلا حالة؛ الربط الفعلي بالتثبيتات والتراخيص في M4 (`installation_features` وfeatures snapshot داخل الترخيص الموقّع).

### جداول مؤجلة من نطاق M2 (SCC-ADR-016)
- `customer_users` — لا استخدام وظيفي لها في v1 (لا بوابة عميل، خطة التنفيذ §1.3)؛ تُنشأ عند الحاجة وفق §14.
- `releases` — نطاق M9 (Releases / Updates / Approval)؛ لن تُنشأ قبل مرحلتها.

## 0.م3 الجداول المنشأة فعليًا في M3

### installations
- `id` ULID, `uid` (26, **فريد** — المعرّف الخارجي للتثبيت), `customer_id` (FK customers, restrict), `product_id` (FK products, restrict), `name` (150), `status` (pending_activation/active/suspended/maintenance/expired/archived — مفهرس، الافتراضي pending_activation), `db_strategy` (shared_database/database_per_tenant، الافتراضي shared_database), `tenant_id` (100, nullable — معرف وصفي لنظام العميل فقط، لا يستعلم SCC من قواعد العملاء), `activated_at`, `suspended_at`, `suspend_reason`, `maintenance_started_at`, `maintenance_until`, `maintenance_reason`, `heartbeat_interval_sec` (smallint, الافتراضي 300 — §4.10), `offline_after_missed` (smallint, الافتراضي 3), `notes`, `timestamps` + `softDeletes`.
- آلة الحالة (مواصفات البناء §6.1): `pending_activation → active/archived`، `active → suspended/maintenance/archived`، `suspended → active/archived`، `maintenance → active/archived`، `expired → active/archived` (مدرجة لاكتمال الآلة؛ الوصول إلى/الخروج من expired آلي عبر محرك التراخيص M4 ولا يُقبل يدوياً)، و`archived` نهائي. الانتقالات فقط عبر `SetInstallationStatusAction` مع سبب إلزامي، والانتقالات غير المسجلة تُرفض وتُسجل (`installations.status_rejected`).
- لا يُنشأ تثبيت إلا لعميل `active` ومنتج `active` — يُفرض خادمياً في `CreateInstallationAction`.
- `uid` ليس mass-assignable — يولَّد في `CreateInstallationAction` فقط (ULID).

### installation_credentials
- `id` ULID, `installation_id` (FK installations, cascade), `key_id` (64, **فريد** — صيغة `scc_<ulid32>`، يُرسل لاحقاً في ترويسة X-SCC-Key-Id في M6), `secret_encrypted` (نص — السر مشفر في السكون عبر Laravel encrypted cast), `status` (active/rotating/revoked — مفهرس), `expires_at`, `last_used_at`, `rotated_at`, `revoked_at`, `revoked_reason`, `timestamps` + `softDeletes`.
- السر يُعرض نصًا **مرة واحدة** عند الإنشاء/التدوير (flash عبر الجلسة) ولا يوجد أي مسار استرجاع؛ سجل التدقيق يوثق `key_id` فقط ولا يحتوي السر.
- التدوير: ينشئ اعتماداً جديداً `active` ويجعل القديم `rotating` مع `expires_at = now + scc.credentials.rotation_overlap_hours` (افتراضي 48 ساعة) — مفتاحان صالحان أثناء التداخل (مواصفات البناء §5، خطة التنفيذ §4.8). `revoked` حالة نهائية تمنع الاستخدام خادمياً عبر `isUsable()`.

### deployments
- `id` ULID, `installation_id` (FK installations, cascade), `component_id` (FK product_components, restrict), `hosting_type` (customer_hosted/provider_hosted — مفهرس), `isolation` (shared_environment/dedicated_environment), `base_url` (255, nullable), `version` (50, nullable — نص إصدار النشر حتى M9), `status` (planned/deployed/degraded/offline/decommissioned — مفهرس), `notes`, `timestamps` + `softDeletes`.
- آلة حالة النشر (SCC-ADR-017): `planned → deployed/decommissioned`، `deployed → degraded/offline/decommissioned`، `degraded → deployed/offline/decommissioned`، `offline → deployed/degraded/decommissioned`، و`decommissioned` نهائي وغير قابل للتعديل. عبر `SetDeploymentStatusAction` مع سبب إلزامي.
- قيد سلامة: المكون يجب أن يتبع منتج التثبيت نفسه (يُفرض في `CreateDeploymentAction`/`UpdateDeploymentAction`).

### مؤجل من نطاق M3 (SCC-ADR-017)
- `deployment_release_history` وعمود `deployments.installed_release_id` — مرتبطان بجدول `releases` (نطاق M9 وفق SCC-ADR-003/ADR-016)؛ يُنشأن في M9 وفق §14.

## 0.م4 الجداول المنشأة فعليًا في M4 (SCC-ADR-019)

### signing_keys
مفاتيح توقيع التراخيص Ed25519 — `kid` فريد، `public_key_hex` عام للتوزيع، `private_key_encrypted` مشفر في السكون (لا يُعرض ولا يُسجل)، `status` (active/retired — التدوير عبر kid، لا حذف إطلاقاً).

### licenses
ترخيص مرتبط بالتثبيت — `status` (draft/active/grace/suspended/expired/revoked عبر Actions فقط)، `starts_at/ends_at` UTC، `grace_period_days` (افتراضي 7)، `limits` JSON (`max_devices/max_users`)، `features` لقطة المفاتيح الممكنة وقت التوقيع، `version` يزيد مع كل إعادة توقيع، `signed_token/last_issued_token_kid` آخر JWS موقّع، وأعمدة الانتقالات (activated/suspended/grace_started/expired/revoked + الأسباب). فهرس مساعد `(installation_id, status)` لقيد «ترخيص غير نهائي واحد لكل تثبيت» (القيد في الخدمة) وفهرس `(status, ends_at)` للفحص اليومي.

### license_events — Append-only
سجل تاريخي ثابت — `type` (issued/activated/renewed/extended/suspended/resumed/revoked/expired/grace_entered/expiry_warning/status_rejected)، `actor_id` (foreignId→users)، `actor_type` (user/system)، `payload` JSON. بلا updated_at وبلا مسارات تعديل أو حذف.

### subscriptions
فترة الخدمة التجارية — `status` (active/pending_renewal/expired/cancelled)، `period_start/period_end` (لا تُخلط بتواريخ الترخيص)، `license_id` اختياري (شرط: نفس التثبيت)، `external_ref`, `notes`.

### subscription_events — Append-only
`type` (created/renewed/cancelled/expired/license_linked/status_rejected) مع `payload` (التجديد يحمل successor_id).

### installation_features
تجاوز الميزة للتثبيت (FR-FEAT-002) — `is_enabled`, `source` (override في v1؛ plan محفوظ لمستقبل)، `updated_by` (foreignId→users)، فريد `(installation_id, product_feature_id)`. غياب الصف = افتراضي المنتج.

### مؤجل من نطاق M4 (SCC-ADR-019)
- جداول المالية (`service_plans`, `invoices`, `payments`, ...) تُنشئ في مراحلها وفق §14.

### devices (M7)

جدول الأجهزة التابع للتثبيت (خطة التنفيذ §4.11، مواصفات البناء §5/§6.3، SCC-ADR-022): `device_uid` فريد داخل التثبيت حصراً — Unique مركب على `(installation_id, device_uid)`؛ `type` من قائمة مغلقة (android/ios/windows/macos/linux/web)؛ `os_name/os_version/app_version/app_user_ref` بيانات تعريف اختيارية مصغرة (تقليل جمع البيانات الشخصية)؛ `status` آلة الحالة §6.3 (`active/unregistered/blocked` — الانتقالات عبر Actions فقط)؛ `first_seen_at` لا يتغير أبداً و`last_seen_at` يتحدث عند register/check؛ `blocked_at/block_reason` عند الحظر الإداري بسبب إلزامي وتُنظف عند فك الحظر (الأثر التاريخي في Audit). لا مسار حذف — إلغاء التسجيل لا يمسح بيانات الجهاز. فهارس: `(installation_id, status)` لعدّ الحد (FR-LIC-008) و`last_seen_at` للفلاتر.

## 0.م5 الجداول المنشأة فعليًا في M5 (SCC-ADR-020)

### service_plans
خطط الخدمة والأسعار — `code` (فريد، ثابت بعد الإنشاء)، `name`، `product_id` اختياري (FK restrict)، `unit_price` DECIMAL(15,2)، `currency` (افتراضي إعداد `billing_default_currency`)، `billing_period` (one_time/monthly/quarterly/semiannual/annual)، `status` (draft/active/retired — آلة المنتجات عبر Actions، retired نهائي). تعديل السعر لا يمس البنود الصادرة (لقطة سعرية في البند).

### invoice_sequences
عدّاد الترقيم السنوي — `scope` + `year` فريدان مع `next_number`. توليد `INV-{year}-{seq}` عبر InvoiceNumberService داخل معاملة مع lockForUpdate؛ القيد الفريد ضمان السلامة مستقلاً عن المحرك.

### invoices
الفاتورة — `number` (فريد)، `customer_id` (FK restrict)، `subscription_id` اختياري (شرط: العميل عبر التثبيت)، `status` (draft/issued/partially_paid/paid/void عبر Actions فقط)، `currency`، `issued_at/issued_by`، `due_date`، `subtotal/tax_total/total/paid_amount` DECIMAL(15,2)، `voided_at/void_reason`. **overdue مشتقة وليست حالة** (استحقاق فات + رصيد موجب، فهرس status+due_date). الانحدار paid→partially_paid/issued فقط عبر عكس دفعة موثق (SCC-ADR-020-4).

### invoice_items
بند الفاتورة — لقطة سعرية خادمية: `quantity` DECIMAL(12,2)، `unit_price` DECIMAL(15,2)، `discount` (مبلغ ≤ السطر)، `tax_rate` (0–100 يدوي)، `line_total` محسوب بـ MoneyMath (bcmath، half-up للبند) — لا يُقبل من العميل إطلاقاً. `service_plan_id` اختياري كمرجع الخطة.

### payments
الدفعة — `customer_id`، `status` (pending/confirmed/failed/reversed عبر Actions فقط)، `amount` DECIMAL(15,2)، `currency`، `method` (cash/bank_transfer/cheque/card/other)، `external_ref` **فريد** (منع تكرار الدفع §4.6-4)، أعمدة الانتقالات (confirmed/failed/reversed + الأسباب والمستخدمون). لا حذف لدفعة مؤكدة — العكس موثق فقط.

### payment_allocations
توزيع الدفعات على الفواتير — `payment_id`، `invoice_id`، `amount` DECIMAL(15,2)، `allocated_by`. القيود في الخدمة تحت قفل صفّي: الدفعة confirmed فقط، الفاتورة issued/partially_paid فقط، تطابق العملة، المبلغ ≤ المتاح و≤ الرصيد. عند العكس تبقى الصفوف وثيقة ويحال أثرها (allocation_neutralized) ويعاد حساب الأرصدة.

### financial_events — Append-only
السجل المالي المفصل — `entity_type` (service_plan/invoice/payment/payment_allocation)، `entity_id`، `type` (plan_*/invoice_*/payment_*/allocation_* بما فيها الرفوض)، `actor_id` (foreignId→users)، `payload` JSON، `occurred_at`. بلا updated_at وبلا مسارات تعديل؛ أحداث الرفض تُكتب خارج معاملة العملية الرافضة (SCC-ADR-019-10).

### مؤجل من نطاق M5 (SCC-ADR-020)
- `credit_notes/refunds` و`currencies` و`exchange_rates` — «عند اعتمادها» في §5.5؛ العكس عبر reversed يغطي v1، والعملة عمود نصي بلا تحويل.
- تصدير/طباعة الفواتير PDF — عرض لاحق دون مساس النموذج.

## 1. مخزون الكيانات حسب المجال (خطة التنفيذ §5)

| المجال | الجداول |
|---|---|
| الهوية (M1) | `users`, `roles`, `permissions`, جداول الربط, أحداث الدخول والأمان |
| العملاء والمنتجات (M2) | `customers`, `customer_contacts`, `customer_users`, `products`, `product_components`, `product_features`, `releases` |
| التثبيتات والنشر (M3) | `installations`, `installation_credentials`, `deployments`, `deployment_release_history` |
| الترخيص والاشتراك (M4) — **منشأة فعلياً** | `signing_keys`, `licenses`, `license_events`, `subscriptions`, `subscription_events`, `installation_features` |
| المالية (M5) — **منشأة فعلياً** | `service_plans`, `invoice_sequences`, `invoices`, `invoice_items`, `payments`, `payment_allocations`, `financial_events` — المؤجلة: `credit_notes/refunds`, `currencies`, `exchange_rates` |
| الأجهزة والمراقبة (M6/M7/M10) — **M6/M7 منشأتان فعلياً** | `heartbeats`, `connection_status_history` (M6)، `devices` (M7)، المؤجلة: `alerts` (M10 وفق §8-M10) |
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

- لا تثبيت لعميل أو منتج غير نشط — **منفذ في M3** (`CreateInstallationAction` خادمياً + قوائم المعالج تعرض النشطين فقط).
- فريد على `(installation_id, device_uid)` في الأجهزة (M7).
- ترخيص غير نهائي واحد لكل تثبيت (`draft/active/grace/suspended`) — **منفذ في M4** (فحص خدمة في الإصدار والتفعيل + فهرس مساعد `(installation_id, status)` وفق مواصفات البناء §5.1).
- رقم فاتورة فريد ضمن نطاقه (M5).
- `audit_logs` بلا واجهات تعديل أو حذف، وصلاحيات DB الإنتاجية تمنع UPDATE/DELETE عليها (M1).
- UID فريد للتثبيت — **منفذ في M3** (فهرس فريد + توليد فقط في Action).
- الاعتماد مرتبط بتثبيته — **منفذ في M3** (FK + فحص في Rotate/Revoke).
- إلغاء الاعتماد يمنع استخدامه — **منفذ في M3** (`revoked` نهائية + `isUsable()`؛ الفرض الفعلي على طلبات Connector في وسيط M6).

## 5. جداول M6 المنشأة فعلياً (Connector API والمراقبة — SCC-ADR-021)

| الجدول | الحقول الأساسية | ملاحظات |
|---|---|---|
| `heartbeats` | id (ULID), installation_id FK, deployment_id FK nullable, received_at, app_version, connector_version, health (ok/degraded), metrics JSON ≤ 4KB, ip | سجل إلحاقي بلا timestamps؛ فهرس `(installation_id, received_at)` + `received_at` للتنظيف؛ احتفاظ 90 يوماً (إعداد `heartbeats_retention_days`) |
| `connection_status_history` | id (ULID), installation_id FK, status (never_connected/online/offline), from_at, to_at nullable | صف عند كل تحوّل فقط؛ الصف الجاري to_at = null؛ فهرس `(installation_id, from_at)`؛ احتفاظ سنتان |
| `api_nonces` | id (ULID), key_id, nonce, expires_at | قيد فريد `(key_id, nonce)` — منع Replay ذرّي؛ حياة = max(2×clock_skew, 600s)؛ تنظيف يومي |
| `idempotency_records` | id (ULID), key_id, idempotency_key, endpoint, request_hash, response_status, response_body, expires_at | قيد فريد `(key_id, idempotency_key)`؛ الاستجابات 2xx فقط؛ حياة 24 ساعة؛ تنظيف يومي |
| `connector_commands` | id (ULID), installation_id FK, type (القائمة البيضاء), payload JSON ≤ 4KB, status, idempotency_key nullable, created_by FK users, delivered_at, result JSON, result_at, expires_at | قيد فريد `(installation_id, idempotency_key)`؛ آلة pending → delivered → succeeded/failed + expired؛ فهرس `(installation_id, status, created_at)` |

أعمدة M6 على `installations`: `connection_status` (مشتق، مفهرس), `last_heartbeat_at`, `last_seen_ip`, `connector_version`, `connector_components` JSON, `environment_meta` JSON, `handshake_at`.

من مجال §5.6: `devices` منشأة فعلياً في M7 (SCC-ADR-022)؛ المؤجل: `alerts` (M10 وفق §8-M10). جداول التحديث منشأة فعلياً في M9 (§7).

علاقات M6: Installation 1—N Heartbeat؛ Installation 1—N ConnectionStatusHistory؛ Installation 1—N ConnectorCommand؛ ConnectorCommand N—1 User (created_by، users.id داخلي bigint — ADR-019).

## 6. جداول M8 المنشأة فعلياً (الدعم الفني — SCC-ADR-023)

| الجدول | الحقول الأساسية | ملاحظات |
|---|---|---|
| `support_sessions` | id (ULID), installation_id FK, requested_by FK users, agent_id FK users, status (آلة §6.4), scopes JSON, reason, requested_duration_min, approved_via (approval_link/preauthorization), support_authorization_id FK nullable, approved_at, approval_deadline_at, session_token_encrypted (مشفر — Laravel Crypt), started_at, expires_at, ended_at, ended_by FK users nullable, ended_reason | فهرس `(installation_id, status)` و`(status, expires_at)` و`approval_deadline_at` — المراقبة الحية والانتهاء المجدول كل دقيقة |
| `support_approval_tokens` | id (ULID), session_id FK (cascade), token_hash unique (SHA-256 — الخام لا يخزن إطلاقاً §10), expires_at, consumed_at, consumed_ip, decision (approved/rejected) | الاستهلاك الذري بتحديث شرطي `consumed_at IS NULL` — أحادي الاستخدام بغض النظر عن سباق القرارين؛ صلاحية الرابط = support_approval_ttl_hours |
| `support_authorizations` | id (ULID), installation_id FK, scopes JSON, valid_until, created_by_customer_ref, notes, created_by FK users, revoked_at, revoked_by FK users nullable, revoke_reason | التفويض المسبق معطّل افتراضياً (إعداد support_preauthorization_enabled=false)؛ فهرس `(installation_id, revoked_at)` |
| `support_events` | id (ULID), session_id FK (cascade), type (القائمة المغلقة لكل Scope), scope, detail JSON ≤ 1KB, source (connector), occurred_at | كل حدث يُسجل أيضاً في audit_logs بـ support_session_id؛ فهرس `(session_id, occurred_at)` |

تغيير M8 على `audit_logs`: عمود `support_session_id` من unsignedBigInteger إلى `string(26)` ليتسع لمعرفات ULID — كل قيمه null قبل M8 فالتحويل آمن.

علاقات M8: Installation 1—N SupportSession؛ Installation 1—N SupportAuthorization؛ SupportSession 1—N SupportEvent؛ SupportSession 1—1 SupportApprovalToken؛ SupportSession N—1 SupportAuthorization (عند الاستخدام)؛ SupportSession/SupportEvent مرتبطة بأحداث Audit عبر support_session_id.

من مجال §5.7: `update_approvals` و`update_reports` منشأتان فعلياً في M9 (SCC-ADR-024 — راجع §7 أدناه).

## 7. جداول M9 المنشأة فعلياً (الإصدارات والتحديثات — SCC-ADR-024)

| الجدول | الحقول الأساسية | ملاحظات |
|---|---|---|
| `releases` | id (ULID), product_id FK, component_id FK product_components, version (semver — تحقق صارم في Action), channel (stable/beta), notes, status (آلة §7: draft → released → withdrawn), is_mandatory, mandatory_after, download_url, checksum_sha256 (إلزامي مع الرابط — 64 hex), released_at, created_by FK users | قيد فريد `(product_id, component_id, version)`؛ فهرس `(product_id, status)` ضمني بالفريد + `channel` و`mandatory_after`؛ v1 بلا إصدارات على مستوى المنتج (كل إصدار موجّه لمكون — SCC-ADR-024) |
| `update_approvals` | id (ULID), installation_id FK, release_id FK, status (آلة §7: pending → approved/rejected/expired/cancelled), requested_by FK users, approved_at, approved_via (approval_link), approval_deadline_at, consumed_at, decided_ip, cancelled_by FK users nullable, cancel_reason | فهرس `(installation_id, release_id, status)` و`approval_deadline_at` للانتهاء المجدول كل دقيقة؛ الموافقة المعتمدة صالحة حتى المهلة لاستقبال started وتستهلك عند أول succeeded |
| `update_approval_tokens` | id (ULID), approval_id FK (cascade), token_hash unique (SHA-256 — الخام لا يخزن إطلاقاً §10), expires_at, consumed_at, consumed_ip, decision | نمط M8 حرفياً: الاستهلاك الذري بتحديث شرطي `consumed_at IS NULL` — أحادي الاستخدام مهما تسابق القراران |
| `update_reports` | id (ULID), installation_id FK, component_id FK product_components, from_release_id FK nullable, to_release_id FK, update_approval_id FK nullable, status (started/succeeded/failed), error_summary ≤ 2000, source (connector), reported_at | صفوف إلحاقية بلا تعديل أو حذف؛ فهرس `(installation_id, to_release_id, reported_at)` و`reported_at`؛ from_release_id يسجل إشارة النشر الحالية لحظة التقرير |
| `deployment_release_history` | id (ULID), deployment_id FK (cascade), from_release_id FK nullable, to_release_id FK, update_report_id FK nullable, changed_at | صف عند كل تغيير لإصدار النشر — التغيير الوحيد المسجل تقرير succeeded من القناة (لا تعديل يدوي خارجها) |

تغيير M9 على `deployments`: عمود `installed_release_id` FK nullable إلى releases (nullOnDelete) — مؤجل من M3 عمداً إلى M9 (SCC-ADR-016 §1)؛ تقرير succeeded وحده يضبطه مع version.

علاقات M9: Product 1—N Release؛ ProductComponent 1—N Release؛ Installation 1—N UpdateApproval؛ Release 1—N UpdateApproval/UpdateReport؛ Deployment 1—N DeploymentReleaseHistory؛ UpdateApproval 1—1 UpdateApprovalToken؛ UpdateReport N—1 UpdateApproval (سلسلة الإثبات).

قواعد العرض المتاح (SCC-ADR-024): الإصدارات released حصراً تظهر في `available_updates`؛ والمقارنة دلالية عبر `Semver` — الإصدار غير القابل للتحليل لا يعرض متاحاً أبداً، وإصدار النشر غير المعروف (null) يعرض أحدث released للمكون حصراً.

## 8. جداول M10 المنشأة فعلياً (التنبيهات — SCC-ADR-025)

### alerts — مركز التنبيهات الداخلية
- أعمدة: `id` (ULID)، `type` (قائمة مغلقة: offline_detected، connection_returned، license_expiry_warning، license_grace_entered، license_expired، subscription_expiry_warning، subscription_expired)، `severity` (info/warning/critical — مشتقة خادمياً من النوع)، `subject_type`/`subject_id` (polymorphic نصي — License/Subscription/Installation)، `installation_id` (FK nullable nullOnDelete — فلترة وعرض مباشر)، `title`، `body`، `meta` (json nullable)، `email_queued_at` (nullable — وقت صفّ بريد التنبيه في Queue)، `acknowledged_at`، `acknowledged_by` (FK users nullable)، `timestamps`.
- فهارس: `type`، `severity`، `subject_type`، `subject_id`، `installation_id`، `email_queued_at`، `acknowledged_at`، `(acknowledged_at, created_at)`، `(type, created_at)` — قوائم الفلاتر وPagination (§11).
- الإنشاء حصراً عبر `RaiseAlertAction` — لا مسارات تعديل أو حذف HTTP؛ الإقرار تحديث شرطي بمعاملة واحدة مع Audit (أول إقرار حصراً، لا استبدال أثر).
- مصادر التنبيه مرة واحدة لكل حدث: التحوّل يُلتقط مرة في `ConnectionStatusService` (§6.5: تنبيه واحد لكل تحوّل)، وعتبات الانتهاء تفحص أحداث التحذير السابقة (نمط M4: SCC-ADR-019 §5).

علاقات M10: Alert N—1 Installation (اختياري)؛ Alert N—1 subject polymorphic؛ Alert N—1 User عبر acknowledged_by. جداول المصادر القائمة لا تتغير — alerts طبقة عرض فوق الأحداث الموجودة.

الحد المعروف: التنبيه ليس ضمانة توصيل بريد — البريد اختياري عبر إعداد `alert_email_recipients` (فارغ افتراضياً = داخلي فقط)، وفشل البريد لا يعيد رفع التنبيه (§11: Queue مع إعادة محاولة الـ Mailable نفسه).
