# SCC — المراجعة الأمنية الشاملة (M12)

> المرجع: خطة التنفيذ §M12 «مراجعة أمنية، IDOR، Privilege Escalation، Replay، Rate Limit».
> التاريخ: 2026-12-05. المنهجية: مراجعة خارطة التهديدات §10 سطرًا سطرًا مقابل الضوابط والاختبارات المثبتة،
> مع فحص فعلي للكود على النقاط الحارة، ثم إصلاح النواقص المكتشفة وإثبات كل إصلاح باختبار.

## 1. نطاق المراجعة والمنهجية

- **الأصول المراجَعة:** كل مسارات HTTP الإدارية (154 مسارًا خلف `auth + user.active + iam.session` مع
  `permission:*` لكل مجموعة)، قناة Connector الموقعة (HMAC)، المسارات العامة الموقعة (روابط الموافقة)،
  أوامر التشغيل CLI، قوالب العرض، التبعيات، والنسخ الاحتياطي.
- **المصفوفة المرجعية:** خطة التنفيذ §10 (13 تهديدًا و14 ضابطًا)، §9.1 (أنواع الاختبارات الأمنية)،
  THREAT_MODEL.md (سطوح M1–M11).
- **الأدوات:** قراءة تدقيقية للكود على النقاط الحارة، تشغيل حزمة `tests/Security` كاملة (62 اختبارًا قبل
  M12)، فحص `composer audit`، فحص خامات العرض (CDN)، ومحاولة فعلية للاستعادة من نسخة عُبثت بها.

## 2. خارطة المراجعة — التهديد مقابل الضابط والدليل

| # | التهديد (§10) | الضوابط المطبقة | الدليل (اختبار/ملف) | الحكم |
|---|---|---|---|---|
| 1 | IDOR بين العملاء والتثبيتات | كل استعلام يبدأ من الممثل المصادق؛ ULID للكيانات المعروضة؛ NOT_FOUND موحّد بلا كشف وجود | `CustomerProductAccessTest`، `SupportAccessControlTest`، `UpdatesAccessControlTest`، `DevicesEndpointTest::not_found` | مغلق |
| 2 | IDOR على جلسات الدعم | الجلسة تُربط بـ installation_id من الاعتماد المصادق حصراً | `SupportSessionsController` (whereKey + installation_id)، `SupportEventsConnectorTest` | مغلق |
| 3 | تصعيد الصلاحيات الذاتي | منع تعديل أدوار/صلاحيات/حالة الذات + Audit للمحاولة | `AccessControlTest::admin_cannot_escalate` | مغلق |
| 4 | Deny-by-default | بلا أدوار = منع كامل؛ 68 صلاحية مغلقة القوائم | `AccessControlTest::user_without_any_role`، RolesAndPermissionsSeeder | مغلق |
| 5 | فصل مصالح الدعم | الدعم لا يدير المستخدمين ولا التفويضات؛ إقرار التنبيهات صلاحية مستقلة | `SupportAccessControlTest`، `AlertsTest::acknowledge_requires_dedicated_permission` | مغلق |
| 6 | Replay القناة | Timestamp ±5 دقائق + Nonce فريد بمنع تكرار ذري + hash_equals | `ConnectorAuthTest` (20 اختبارًا: replay/nonce/skew/future) | مغلق |
| 7 | Replay روابط الموافقة | توقيع أحادي الاستخدام + تخزين Hash حصراً + استهلاك ذري | `ApprovalLinkTest`، `UpdateApprovalFlowTest`، `SupportEventsConnectorTest` | مغلق |
| 8 | Rate Limit — تسجيل الدخول | throttle:login (10/د لكل بريد+IP) + قفل 5 فشل/15 د | `UnauthorizedAccessTest`، `LoginFlowTest` | مغلق |
| 9 | Rate Limit — قناة Connector | حد لكل key_id (افتراضي 60/د) — لا حد عام مشترك | `ConnectorAuthTest::rate_limit_per_key_id`، `rate_limit_is_per_credential` | مغلق |
| 10 | **Rate Limit — تحدي TOTP** | **مكتشف في هذه المراجعة:** بلا حد محاولات، رمز 6 خانات قابل للكسر بعد اختراق كلمة المرور | **§3-م12-1** | **مصلَّح في M12** |
| 11 | تزوير Heartbeat | الربط بالتثبيت من Key ID المصادق — installation_id من الجسم مُهمَل | `ConnectorAuthTest::body_installation_id_is_ignored` | مغلق |
| 12 | تجاوز حد الأجهزة | فرض max_devices خادمياً قبل أي كتابة؛ إعادة تسجيل الجهاز المحظور مرفوضة | `DevicesEndpointTest::register_enforces_limit`، `DeviceLifecycleE2ETest` | مغلق |
| 13 | Tenant leakage | سياق صريح إلزامي + Global Scope يرفض بلا سياق + Resolver فاشل مغلق | `tests/Isolation` (28 اختبارًا في النموذجين) | مغلق |
| 14 | العبث بـ Audit | Append-only تطبيقياً + حذف/تحديث يرمي استثناءً + بلا مسارات HTTP | `AuditImmutabilityTest`، `SupportAccessControlTest` | مغلق |
| 15 | تنظيف أسرار السجلات | تنقيح آلي متكرر للأفراد الحساسة على أي عمق قبل الكتابة | `AuditRedactionTest`، فحوص عدم احتواء token_hash في كل صفحة | مغلق |
| 16 | تكرار الدفع/التحديث | مرجع خارجي فريد للدفعات؛ Idempotency Key للقناة؛ موافقة تستهلك ذرياً | `PaymentAllocationTest::duplicate_reference`، `UpdatesReportTest`، `UpdateReleaseE2ETest` | مغلق |
| 17 | تنزيل حزمة معدلة | checksum_sha256 إلزامي مع download_url + موافقة عميل قبل التوزيع + سحب يلغي المعلق | `ReleaseManagementTest::checksum_required`، `UpdateReleaseE2ETest` | مغلق |
| 18 | **سلسلة توريد أصول العرض** | **مكتشف في هذه المراجعة:** Bootstrap من CDN بلا SRI — اختراق CDN يسمح بحقن JS في لوحة الإدارة | **§3-م12-2** | **مصلَّح في M12** |
| 19 | استعادة نسخة عبثت بها | تحقق sha256 لكل ملف قبل أي تعديل — فشل مغلق بلا بديل | `BackupRestoreTest::restore_rejects_tampered_backup` | مغلق (M12) |
| 20 | استعادة بمفتاح APP_KEY مختلف | مقارنة بصمة sha256 في manifest — رفض صريح بلا بديل صامت | `BackupRestoreTest::restore_rejects_app_key_mismatch` | مغلق (M12) |
| 21 | حذف Audit بالمرور عبر الأرشفة | الأرشفة تصدّر مشفراً ثم تحذف عبر طبقة DB حصراً بعد مطابقة الأعداد — فشل مغلق | `AuditArchivalTest` | مغلق (M12) |

## 3. النتائج والإصلاحات (م12-x)

### م12-1 — غياب حد المحاولات على تحدي TOTP — **مرتفع — مُصلَّح في M12**

- **الاكتشاف:** `POST /2fa/verify` و`/2fa/confirm` بلا `throttle` وبلا عدّاد داخلي. كلمة المرور المخترقة
  تتيح تفجير 10⁶ تركيبة لرمز TOTP — مع سماحية ±1 نافذة، الكسر عملي دون حد محاولات.
- **الإصلاح:** `RateLimiter::for('2fa')` — 5 محاولات/دقيقة لكل (مستخدم + IP)، مطبَّق على المسارين.
  الرمز الصالح يمر بلا قفل شامل؛ الإغراق يرفض 429؛ كل فشل يبقى موثقاً في Audit (`iam.2fa.challenge_failed`
  من `VerifyTwoFactorChallenge` بلا تغيير).
- **الدليل:** `tests/Security/TwoFactorBruteForceTest` (3 اختبارات: 429 عند السادسة، رمز صالح يمر ضمن
  الحد، confirm محدود أيضاً). لاحقاً 429 لا يوثر على قفل الحساب الدائم — لا رفض خدمة ذاتي.

### م12-2 — أصول CDN بلا SRI (Subresource Integrity) — **مرتفع — مُصلَّح في M12**

- **الاكتشاف:** Bootstrap 5.3.3 (CSS RTL + JS bundle) محمَّل من jsDelivr في `layouts/admin` و`layouts/auth`
  وصفحتي الموافقة العامة **دون** `integrity` — اختراق CDN أو MITM (قبل HSTS) يسمح بحقن JavaScript
  داخل جلسات الإدارة والصفحات العامة.
- **الإصلاح:** `integrity="sha384-…"` + `crossorigin="anonymous"` على كل مرجع CDN — البصمات محسوبة
  من الملفات الفعلية (تطابق القيم المنشورة رسمياً لـ 5.3.3). لا مرجع CDN يبقى بلا SRI.
- **الدليل:** `tests/Security/CdnSubresourceIntegrityTest` — يفشل عند أي مرجع CDN جديد بلا SRI
  (منع رجوع الأصل).

### م12-3 — ترتيب حذف النسخ الاحتياطية يكسر مع اللاحقة العشوائية — **متوسط — مُصلَّح في M12**

- **الاكتشاف:** معرف النسخة كان `Ymd-His-<4 hex عشوائية>` — نسختان في الثانية نفسها قد تترتبان
  معكوساً زمنياً، فيحذف الاحتفاظ (keep=N) نسخة أحدث ويبقي أقدم: آخر N بترتيب الاسم لم يعد آخر N زمنياً.
- **الإصلاح:** اللاحقة 4 أرقام من الميكروثانية — ترتيب زمني صارم دائماً، والاختبار يجري 8 مرات متتالية.
- **الدليل:** `BackupRestoreTest::retention_policy_prunes_backups_beyond_keep` بعد الإصلاح (فشل تقلبي
  أثبت العلة أثناء المراجعة الكاملة).

### م12-4 — rollabck هجرة M6 يفشل على SQLite — **متوسط — مُصلَّح في M12**

- **الاكتشاف:** `down()` لهجرة قناة Connector أسقط عمود `installations.connection_status` المفهرس
  مباشرة — SQLite يرفض (نمط موثق في ADR-005 وعولج في IAM ثم نُسي في M6).
- **الإصلاح:** `dropIndex(['connection_status'])` قبل `dropColumn` — إثبات عملي: تثبيت كامل (18 هجرة)
  → rollback كامل (54 جدول → صفر) → إعادة تثبيت (54 جدول). **§6 من هذه الوثيقة.**

## 4. تبعيات (فحص الاعتماديات)

```text
$ composer audit --format=summary
No security vulnerability advisories found.
```

- 111 حزمة في `composer.lock`؛ الإطار `laravel/framework v12.78.0`؛ PHPUnit 11.5.58 (تخفيض التوافق SCC-ADR-028).
- الحزم المباشرة: laravel/framework، laravel/pint، laravel/tinker، laravel/pail،
  fakerphp/faker، mockery/mockery، nunomaduro/collision، phpunit/phpunit، وحزمة `scc/scc-connector-laravel`
  المحلية (path repository) — لا تبعيات جديدة أُضيفت في M12 (سياسة ADR-009).
- التوصية التشغيلية: `composer audit` ضمن CI عند كل تغيير للقفل — موثق في RUNBOOK §3.

## 5. الفهارس الحارة (مراجعة أداء §M12)

| الجدول | الفهارس | المسار الحار |
|---|---|---|
| heartbeats | `(installation_id, received_at)` مركب + `received_at` + `health` | آخر نبضة + سجل النبضات (حد خادمي 50) |
| connector_commands | `(installation_id, status, created_at)` مركب + `type` + `expires_at` | سحب الأوامر المعلقة كل نبضة |
| audit_logs | `occurred_at` + `action` + `entity_type` + `entity_id` + `actor_type` + `actor_id` + `support_session_id` | القائمة المقسمة + الأرشفة بـ occurred_at |
| connection_status_history | `(installation_id, from_at)` مركب | اكتشاف Offline + تاريخ الحالة |
| api_nonces / idempotency_records | unique مركب | منع التكرار الذري |

اختبارات العدد الثابت للاستعلامات: `tests/Performance` — مراقبة التثبيت بـ 1000 نبضة، قائمة Audit بـ
500 صف، تقارير الفوترة بـ 300 فاتورة — بلا N+1 وبتحديد علوي مطلق للاستعلامات.

## 6. مراجعة Migrations (من الصفر والترقية) — إثبات عملي

```text
migrate (من الصفر)      : 18 هجرة → 54 جدول            ناجح
migrate:rollback (كلها) : 54 جدول → 0 (بعد إصلاح م12-4) ناجح
migrate (إعادة التثبيت) : 54 جدول                       ناجح
```

كل دورة اختبار تعيد `migrate` من الصفر على SQLite في الذاكرة (RefreshDatabase) — مسار التثبيت الجديد
مثبت 577 مرة لكل تشغيل حزمة كاملة.

**المراجعة الثابتة لتوافق MySQL 8 (إغلاق ADR-005):** لا SQL خام في الهجرات (كلها عبر Blueprint المحمول)؛
لا أنواع خاصة بمحرك؛ أطول عمود فريد 255 حرفًا (utf8mb4 = 1020 بايت < حد InnoDB DYNAMIC 3072 بايت)؛
الفهارس المركبة تحت الحد؛ JSON قياسي. **الحدود الموثقة:** التحقق الفعلي يتطلب خادم MySQL غير متوفر في
بيئة التطوير — قبول مخاطر موثق (§7-ر4) مع أن المسار المهاجر بأكمله عبر API محمولة بين المحركين.

## 7. سجل قبول المخاطر (المتبقي مفتوحًا — بلا حرج أو مرتفع)

| # | المخاطرة | الشدة | التبرير والضوابط الحالية | القرار |
|---|---|---|---|---|
| ر1 | Audit ليس immutable مطلقًا أمام مدير قاعدة البيانات | متوسط | حد موثق خطة التنفيذ §10-4؛ الحماية الإنتاجية تُنفذ عند التأسيس: `REVOKE UPDATE, DELETE ON audit_logs FROM 'scc_app'` (RUNBOOK §5) — خطوة MySQL إنتاجية لا SQLite تطوير | مقبول بشرط التنفيذ عند التأسيس |
| ر2 | أرشيف Audit والنسخ الاحتياطية مشفرة القاعدة بأعمدة التشفير لكن ملفات التخزين نفسها بمسؤولية القرص | متوسط | أرشفة Audit مشفرة application-level (Crypt بـ APP_KEY)؛ نسخة القاعدة بياناتها الخام — النسخ تجب على قرص مقيد الوصول/مشفر أو S3 مشفر موثق في RUNBOOK §8؛ APP_KEY يُحفظ منفصلاً عن النسخة | مقبول مع إجراء RUNBOOK إلزامي |
| ر3 | الأوامر الفورية لا تصل لتثبيت منقطع تمامًا؛ التفعيل/التعليق يصل عند أول اتصال | متوسط | حد معلوم §10-1 — القرار المحلي عبر الترخيص الموقّع يعوّض (الانتهاء المحلي بعد السماح لا يحتاج شبكة) | مقبول (حد تصميمي) |
| ر4 | توافق MySQL غير مختبر حيًا (لا خادم في بيئة التطوير) | متوسط | مراجعة ثابتة كاملة §6 + كل الهجرات عبر Blueprint المحمول + ADR-005 | مقبول حتى توفر خادم — خطوة مطلوبة قبل أول نشر إنتاجي |
| ر5 | Staging بيئة موثقة الإجراءات بلا خادم مخصص فعلي | منخفض | تكوين `.env.production.example` + إجراء نشر/تحقق كامل في RUNBOOK §13؛ أول نشر يمر عبر Staging حصراً | مقبول حتى توفر البنية |
| ر6 | الجداول العابرة (jobs/cache/sessions) خارج النسخة الاحتياطية | منخفض | تُبنى من المخطط وتُفرغ عند الاستعادة — بريد الموافقات قابل لإعادة الصرف؛ لا أثر مالي (الأثر المالي في جداول النطاق المشمولة) | مقبول (قرار ADR-027) |
| ر7 | خامات CDN عبر jsDelivr (مع SRI الآن) | منخفض | SRI يمنع التعديل؛ الإصدار مثبت بالبصمة؛ بديل الاستضافة الذاتية متاح بقرار لاحق | مقبول مع SRI الإلزامي (اختبار مانع للرجوع) |

**الخلاصة:** لا ثغرة حرجة أو عالية مفتوحة دون قبول مخاطر موثق — بند قبول M12 مستوفى. النتيجتان
المرتفعتان المكتشفتان (م12-1، م12-2) عولجتا في هذه المرحلة نفسها مع اختبارات مانعة للرجوع.

## 8. حدود موثقة (تبقى كما هي — لا ادعاء عكسها)

1. لا يصل أمر فوري إلى تثبيت غير متصل تمامًا.
2. لا يمكن مسح جهاز عن بُعد دون آلية إدارة أجهزة مستقلة.
3. Heartbeat لا يثبت سلامة كل وظائف التطبيق.
4. Audit ليس immutable مطلقًا إذا أمكن لمدير قاعدة البيانات تعديله (ر1).
5. Rollback يعتمد على آلية النشر.
6. الدعم الإداري الكامل يتطلب تكاملاً فعليًا مع التطبيق المستهدف.
7. النسخة الاحتياطية غير المختبرة ليست ضمانًا للاستعادة — اختبار الاستعادة الدوري إجراء إلزامي (RUNBOOK §8).
