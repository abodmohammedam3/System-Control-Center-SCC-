# SCC — معايير القبول النهائية (خطة التنفيذ §15) — مصفوفة الأدلة M12

> كل بند من البنود العشرين مرتبط بدليله الفعلي: اختبار آلي أخضر، أو أمر تشغيل حي موثق في RUNBOOK،
> أو وثيقة مراجعة. الحزمة الكاملة عند التسليم: 577 اختبارًا أخضر (2985 تأكيدًا) في 7 مجموعات
> (Unit / Feature / Integration / Isolation / Security / Performance / E2E).

| # | معيار القبول النهائي | الدليل الفعلي |
|---|---|---|
| 1 | إدارة عدة عملاء ومنتجات ومكونات | CRUD كامل عبر الواجهة مع آلات حالة وRBAC وAudit — `CustomerManagementTest`، `ProductManagementTest`، `ComponentsAndFeaturesTest`؛ مسار E2E-A ينشئ السلسلة كاملة عبر HTTP |
| 2 | عدة تثبيات للمنتج الواحد وبيئات نشر مختلفة | `InstallationManagementTest`، `InstallationDeploymentsTest` (بيئات نشر وأجهزة سحب/ترقية)؛ db_strategy لكل تثبيت |
| 3 | إدارة التراخيص والاشتراكات | `LicenseLifecycleTest` (إصدار/تفعيل/تعليق/استئناف/إبطال/تمديد/تجديد)، `SubscriptionLifecycleTest` (فترات بلا تداخل عبر تجديد موثق) |
| 4 | ترخيص موقّع والتحقق المحلي منه | توقيع Ed25519 (kid + public_key_hex)؛ `LicenseTokenTest` (تلاعب/تبديل UID/مفتاح أجنبي)، `LicenseEndpointTest` — التحقق المحلي عبر LicenseVerifier بلا شبكة؛ زر التحقق المحلي في الواجهة (RUNBOOK §10) |
| 5 | فترة سماح 7 أيام | انتقال active→grace→expired آلي بتقييم يومي + زر فوري؛ `LicenseLifecycleTest::grace`، `ExpiryAlertsTest`؛ افتراضي قابل للضبط `default_grace_period_days` |
| 6 | إدارة الفواتير والمدفوعات والمستحقات | `InvoiceLifecycleTest` (خادمي الحساب، ترقيم سنوي، صرف يجمّد)، `PaymentAllocationTest` (تخصيص/انحدار موثق بالعكس)، `BillingReportsTest` (تحصيل/إيراد/مستحقات) |
| 7 | منع تكرار الدفعات وصحة الأرصدة | مرجع خارجي فريد → `PaymentAllocationTest::duplicate_reference_rejected`؛ الرصيد بـ bcmath DECIMAL؛ E2E-B: جزئية → رصيد → نهائية → paid بلا رصيد |
| 8 | ربط Demo App عبر Connector | حزمة `scc/scc-connector-laravel` + demo/target-app بأوامر حية: `scc:handshake/license/heartbeat/poll/loop` — إثبات حي موثق RUNBOOK §10؛ اختبارات التكامل `tests/Integration` |
| 9 | Heartbeat واكتشاف Offline | كل دقيقة `connector.offline-detection` — تحول واحد لكل تحول في connection_status_history؛ `OfflineDetectionTest`، `HeartbeatTest`؛ إثبات حي (إيقاف النبضات → offline → عودة → online) |
| 10 | رفض التوقيع الخاطئ وReplay | `ConnectorAuthTest` (20 اختبارًا): توقيع خاطئ/nonce مكرر/timestamp خارج النطاق/مفتاح منقوض/سر متداخل التدوير؛ E2E-A يستخدم القناة كاملة |
| 11 | إدارة الأجهزة وحظر جهاز منفرد خادمياً | `DeviceManagementTest` (حظر إداري بسبب إلزامي معزول)، `DevicesEndpointTest` (رفض خادمي + بقاء الجهاز الآخر)؛ E2E-C كامل |
| 12 | جلسات دعم بموافقة أو تفويض مسبق | `ApprovalLinkTest` (رابط موقّع أحادي الاستخدام بلا حساب)، `PreauthorizationTest` (معطّل افتراضياً، نطاق جزئي، إلغاء يمنع الاستخدام)؛ E2E-D كامل |
| 13 | Scopes محددة ومطبعة فعليًا | قائمة مغلقة 5 scopes؛ فرض خادمي على أحداث القناة → `SUPPORT_SCOPE_NOT_ALLOWED`؛ `SupportEventsConnectorTest`؛ E2E-D (مسموح يقبل ومرفوض يرفض وبعد الانتهاء SESSION_NOT_ACTIVE) |
| 14 | موافقة العميل قبل التحديث | رابط موقّع أحادي لكل موافقة؛ الرفض يمنع التنفيذ → UPDATE_NOT_APPROVED؛ النجاح يستهلك الموافقة ذرياً؛ `UpdateApprovalFlowTest`، `UpdatesReportTest`؛ E2E-E كامل |
| 15 | Audit للعمليات الحساسة | `AuditLogger` مركزي في كل Action + تنقيح آلي + append-only؛ `AuditImmutabilityTest`، `AuditRedactionTest`؛ E2E-A/D/E تتحقق من سلاسل Audit كاملة |
| 16 | اختبارات Shared DB isolation | `tests/Isolation/SharedDatabaseTenantIsolationTest` — 19 اختبارًا: قراءة/كتابة/تعديل/حذف/علاقات/Jobs/Export + باب هروب مسجل وتداخل run() |
| 17 | إثبات Database per Tenant | `DatabasePerTenantIsolationTest` — 9 اختبارات على قواعد SQLite فيزيائية مستقلة + إثبات حي `scc:tenancy:per-tenant` (فصل موثق على طبقة القاعدة، beta لا يقرأ/يعدل/يحذف بيانات alpha) |
| 18 | نسخ احتياطي واستعادة مجربة | `scc:backup`/`scc:restore` + manifest بشفائر sha256 وبصمة APP_KEY + احتفاظ؛ `BackupRestoreTest` (دورة كاملة مع عبث مسبق، رفض نسخة عبثت بها قبل أي تعديل، رفض APP_KEY مختلف، احتفاظ)؛ جدولة يومية 01:30؛ إجراء الاستعادة والفصل RUNBOOK §8 |
| 19 | توثيق النشر والتشغيل والاستجابة للحوادث | RUNBOOK §2 (الإنتاج المستهدف)، §8 (النسخ الاحتياطي والاستعادة)، §9 (استجابة الحوادث: تسريب اعتماد، ثغرة مرتفعة، فقدان بيانات، انقطاع Connector)، §13 (Staging)؛ ARCHITECTURE/ERD/OPENAPI/CONNECTOR_PROTOCOL/THREAT_MODEL/SECURITY_REVIEW |
| 20 | لا عيوب حرجة أو عالية غير معالجة دون قبول مخاطر مكتوب | `SECURITY_REVIEW.md` §7 — سجل قبول مخاطر موثق (7 بنود متوسطة/منخفضة، صفر حرجة، صفر عالية مفتوحة)؛ المرتفعتان المكتشفتان في M12 عولجتا فوراً مع اختبارات مانعة للرجوع |

## مسارات E2E الإلزامية (§9.2) — خمسة مسارات خضراء

| المسار | الاختبار | التأكيدات |
|---|---|---|
| A — عميل وتثبيت وترخيص | `CustomerProductLicenseE2ETest` | 39 تأكيدًا — من إنشاء العميل عبر HTTP حتى إعادة التفعيل مع قناة موقعة |
| B — الاشتراك والفاتورة | `SubscriptionInvoicePaymentE2ETest` | 27 تأكيدًا — جزئية → رصيد → نهائية → paid → أثر التجديد على الترخيص |
| C — الجهاز | `DeviceLifecycleE2ETest` | 33 تأكيدًا — تسجيل، حد خادمي، حظر، رفض خادمي، استمرار الآخر |
| D — الدعم | `SupportSessionE2ETest` | 29 تأكيدًا — طلب، موافقة بلا حساب، بدء، scope مسموح/مرفوض، انتهاء، Audit |
| E — التحديث | `UpdateReleaseE2ETest` | 37 تأكيدًا — إصدار، رفض العميل يمنع التنفيذ، موافقة، بدء، نجاح، استهلاك |

## الأداء (§9.1 — Performance)

`tests/Performance` — مراقبة التثبيت بـ 1000 نبضة (لا N+1، حد مطلق للاستعلامات)، قائمة Audit بـ 500 صف،
تقارير الفوترة بـ 300 فاتورة مع تخصيصات — والفهارس الحارة موثقة في SECURITY_REVIEW §5.
لوحة التحكم مغطاة من M10: `DashboardTest::query_count_stability` + أرقام من البيانات الفعلية.
