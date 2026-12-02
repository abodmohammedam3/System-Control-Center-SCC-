# SCC — نموذج البيانات (ERD)

> **الحالة في M0:** مخزون مفاهيمي فقط. لا تُنشأ جداول وظيفية في M0 (ممنوع صراحة — خطة التنفيذ §14). يعتمد ERD التفصيلي لكل مرحلة قبل كتابة Migrations الخاصة بها، ويُحدَّث هذا الملف مع كل دفعة migrations.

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
