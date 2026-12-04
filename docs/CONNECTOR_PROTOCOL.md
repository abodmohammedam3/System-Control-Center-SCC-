# SCC — بروتوكول Connector والمصادقة

> **الحالة:** معتمد ومُنفَّذ في M6 — مطابق لخطة التنفيذ §4.7–4.10 ومواصفات البناء §7، وبقرارات SCC-ADR-021. المراجعة الأمنية للصيغة موثقة في DECISIONS.md.

## 1. مبادئ عامة

- كل الاتصالات **Outbound HTTPS** من نظام العميل إلى SCC — لا Webhook وارد إلى العميل.
- JSON فقط، مسار الأساس `/api/connector/v1`، إصدار القناة في المسار (versioning بالمسار).
- استجابة موحدة من كل نقطة: `{ "ok": true|false, "data": {}, "error": {"code","message","details"?}, "server_time": "ISO-8601 UTC" }`.
- Connector لا يفترض وجود Cron أو Queue Worker لدى العميل — Heartbeat انتهازياً عند طلبات التطبيق + Polling عند أي فرصة.
- فصل قنوات كامل: قناة Connector بجلسة الإدارة لا تتفاعل، وقناة الإدارة لا تصل إلى نقاط Connector.

## 2. وظيفتا توقيع منفصلتان

| الغرض | الخوارزمية | المفتاح |
|---|---|---|
| مصادقة طلبات Connector → SCC | HMAC-SHA256 | سر خاص بكل اعتماد (32 بايت، يُعرض نصاً **مرة واحدة** عند الإنشاء/التدوير) |
| توقيع التراخيص SCC → Connector | Ed25519 (EdDSA/JWS Compact) | الخاص يبقى في SCC مشفراً؛ العام يوزَّع في Handshake وGET /license؛ `kid` للتدوير |

## 3. ترويسات المصادقة (إلزامية لكل طلب)

| الترويسة | المعنى |
|---|---|
| X-SCC-Key-Id | معرف اعتماد التثبيت (≤ 64 حرفاً) |
| X-SCC-Timestamp | وقت الطلب UTC بالثواني (رقمي) |
| X-SCC-Nonce | قيمة عشوائية فريدة لكل طلب (8–128 حرفاً) |
| X-SCC-Signature | HMAC-SHA256 hex صغيرة (64 حرفاً) |
| X-SCC-Idempotency-Key | اختياري (≤ 128 حرفاً) للعمليات المغيرة للحالة |

### صيغة التوقيع الموثقة (SCC-ADR-021)

```text
message   = METHOD "\n" PATH "\n" TIMESTAMP "\n" NONCE "\n" SHA256HEX(BODY)
signature = HMAC-SHA256(secret, message)   # hex صغيرة
```

- **METHOD**: حروف كبيرة (POST/GET).
- **PATH**: مسار الطلب بعد المضيف **بلا query string** — مثال: `/api/connector/v1/heartbeat`.
- **BODY**: جسم الطلب الخام بايتات (GET جسمه فارغ). يجب أن يطابق ما يُرسل حرفياً.
- المقارنة عبر `hash_equals` فقط (ثابتة زمنياً).

### قواعد الفحص في SCC (بترتيب مقصود)

1. اكتمال الترويسات وشكلها → `MISSING_HEADERS`/`INVALID_SIGNATURE`.
2. حل الاعتماد من `X-SCC-Key-Id` **حصرياً** — الربط بالتثبيت من المفتاح المصادق عليه ولا يُقبل `installation_id` من الجسم.
3. الاعتماد الملغى/المنتهي → `CREDENTIAL_UNUSABLE` فوراً.
4. حد المعدل لكل key_id (الإعداد `api_rate_limit_per_min`، افتراضي 60/دقيقة، نافذة متدحرجة) → `RATE_LIMITED` + `Retry-After`.
5. انحراف الساعة: `|now − timestamp| > clock_skew_sec` (افتراضي 300) → `CLOCK_SKEW`.
6. إدعاء الـ Nonce ذرياً (إدخال فريد `(key_id, nonce)` في `api_nonces`) — تكراره → `REPLAY_DETECTED` حتى لو كان التوقيع صحيحاً. حياة الـ nonce = `max(2 × clock_skew_sec, 600)` ثانية.
7. فحص التوقيع → `INVALID_SIGNATURE`.
8. بعد نجاح المصادقة فقط: فرض حالة التثبيت (suspended/expired/archived → `INSTALLATION_SUSPENDED`؛ maintenance/pending_activation/active مسموحة)، وتحديث `last_used_at` (مقنّن بدقيقة).

### Idempotency

- نفس `(key_id, X-SCC-Idempotency-Key)` مع نفس بصمة الجسم → تعاد **الاستجابة المخزنة حرفياً** (ترويسة `X-SCC-Idempotent-Replay: true`).
- نفس المفتاح بجسم مختلف → `IDEMPOTENCY_CONFLICT` (409).
- الاستجابات 2xx تُخزَّن 24 ساعة (تنظيف مجدول). النبضات بلا مفتاح Idempotency هي نبضات مستقلة مقصودة.

## 4. نقاط النهاية المنفذة في M6

| الطريقة والمسار | الوظيفة |
|---|---|
| POST /handshake | أول ربط: تعريف Connector (إصداره ومكوناته وبيئة محدودة الحقول)، يخزن بيانات الربط، **يفعّل آلياً** تثبيت `pending_activation` عند وجود ترخيص صالح (§6.1)، ويعيد الإعدادات والمفتاح العام والقائمة البيضاء |
| POST /heartbeat | نبضة دورية: تسجل صف heartbeat وترفع الحالة online، وتعيد حالة التثبيت والفواصل الزمنية، ورمز الترخيص إن تغيّر `kid`، ومعرفات الأوامر المعلقة، و`available_updates` فارغة في v1 (نطاق M9) |
| GET /license | أحدث ترخيص موقّع بأي حالة غير مسودة + المفتاح العام المطابق لـ `kid` الرمز. لا رمز إطلاقاً → `LICENSE_EXPIRED`. الحالة الإدارية (suspended/منتهٍ) تصل للـ Connector ليفصل القرار محلياً |
| GET /commands | سحب الأوامر القابلة للتسليم (pending/delivered) الأقدم أولاً (≤ 10) — أول سحب يحول pending → delivered مرة واحدة؛ إعادة السحب تعيد نفس الأوامر لمنع الفقد |
| POST /commands/{id}/result | تقرير نتيجة (succeeded/failed + تفاصيل ≤ 4KB) — Idempotent: أمر نهائي يعيد حالته دون تغيير أو ازدواج تدقيق؛ أمر منتهي المهلة يتحول expired ثم `COMMAND_EXPIRED` |
| POST /devices/register | تسجيل جهاز مع فرض الحدود خادمياً (FR-LIC-008) والحظر — Idempotent؛ القسم `limits` في الاستجابة يوضح max_devices وactive_devices (M7، SCC-ADR-022) |
| POST /devices/check | فحص خادمي قبل السماح بالاستخدام: active → مسموح ويحدّث last_seen؛ blocked → `DEVICE_BLOCKED` مع تسجيل المحاولة؛ غير مسجل/unregistered → `NOT_FOUND` — الفحص لا يسجل تلقائياً |
| POST /devices/unregister | إلغاء تسجيل من القناة — Idempotent (unregistered أصلاً يعيد حالته بلا انتقال)؛ blocked → `DEVICE_BLOCKED` (فك الحظر إداري حصراً)؛ لا مسح لأي بيانات جهاز (§4.11) |

نقاط الأجهزة (`/devices/*`) منفذة في M7 (SCC-ADR-022) وجلسات الدعم (`/support/session/*`) في M8 (SCC-ADR-023) على نفس المصادقة؛ التحديثات (`/updates/report`) تُنفَّذ في مرحلتها (M9) — المسار الموثق في OPENAPI يشير إليها.

## 4.1 نقاط جلسات الدعم (M8 — SCC-ADR-023)

| الطريقة والمسار | الوظيفة |
|---|---|
| GET /support/session/{sessionId} | حالة الجلسة وصلاحياتها المتبقية وهوية الموظف للعرض داخل النظام المستهدف (FR-SUP-008)، والرمز المستقل قصير العمر أثناء النشاط حصراً. الجلسة حصراً لتثبيت الاعتماد المصادق — غير ذلك NOT_FOUND. الجلسة التي تجاوزت مدتها تُنهى آلياً فوراً ثم تعاد بحالة ended |
| POST /support/session/{sessionId}/events | تسجيل العمليات المنفذة أثناء الجلسة — Idempotent خلف X-SCC-Idempotency-Key. نوع الحدث من القائمة المغلقة لكل Scope، والنطاق يجب أن يغطيه Scopes الجلسة — وإلا `SUPPORT_SCOPE_NOT_ALLOWED` (403)؛ جلسة غير نشطة `SESSION_NOT_ACTIVE` (409) مع تطبيق الانتهاء التلقائي إذا سبق انتهاء المدة |

الأنواع المغلقة لأحداث الدعم لكل Scope (§7.6):

| Scope | أنواع الأحداث المسموحة |
|---|---|
| view_status | `status.viewed` |
| view_logs_redacted | `logs.viewed` |
| manage_devices | `device.unregistered`, `device.blocked` |
| toggle_maintenance | `maintenance.entered`, `maintenance.exited` |
| manage_features | `feature.enabled`, `feature.disabled` |

أكواد خطأ M8 الجديدة: `SESSION_NOT_ACTIVE` (409)، `SUPPORT_SCOPE_NOT_ALLOWED` (403) — راجع OPENAPI.yaml.

كما أن حمولة استجابة `/heartbeat` تتضمن الآن `support_sessions[]` للجلسات النشطة على التثبيت (المعرف، اسم الموظف، الـ Scopes، بدء/انتهاء، المتبقي، رمز الجلسة) — يلتقطها النظام المستهدف انتهازياً لعرض هوية الموظف وفرض حدود الجلسة محلياً.

## 4.2 نقاط الإصدارات والتحديثات (M9 — SCC-ADR-024)

| الطريقة والمسار | الوظيفة |
|---|---|
| POST /updates/report | تقرير بدء/نجاح/فشل تحديث — Idempotent خلف X-SCC-Idempotency-Key. الحاوية القانونية: أي started/succeeded يشرط موافقة عميل معتمدة داخل مهلتها وغير مستهلكة — وإلا `UPDATE_NOT_APPROVED` (403) («لا تثبيت صامت» — بند قبول M9). تقرير failed لا يشترط موافقة (لا ينفذ شيئاً). النجاح وحده يحدّث إصدار عملية النشر ويستهلك الموافقة ذرّياً — نجاح ثانٍ `UPDATE_ALREADY_INSTALLED` (409). الإصدار يجب أن يكون released ولمكون نشر فعلي في هذا التثبيت — وإلا `UPDATE_RELEASE_UNKNOWN` / `UPDATE_COMPONENT_UNKNOWN` (404 بلا كشف وجودي — IDOR-safe) |

دورة التحديث الكاملة من جهة الـ Connector:

1. النبضة تعيد `available_updates[]`: الإصدارات المنشورة (released) الأحدث دلالياً (Semver MAJOR.MINOR.PATCH) من إصدار عملية النشر الحالية — مع `current_version` و`target_version` و`is_mandatory` المحسوبة (معلمة أو تجاوز `mandatory_after`) و`approval_status` و`checksum_sha256` إن وُجد رابط توزيع.
2. لا بدء دون موافقة: التحديث يبدأ فقط عندما تكون `approval_status = approved` — الموافقة تصدر من جهة العميل عبر رابط موقّع أحادي الاستخدام من SCC (بريد جهة الاتصال)، والفحص خادمي حصراً في SCC عند استقبال التقرير.
3. التقرير: `started` بعد بدء التنفيذ المحلي، ثم `succeeded` أو `failed` مع `error_summary` وصفي ≤ 2000 حرف — الاستجابة تعيد `previous_version` و`target_version` (بند قبول M9: تظهر النتيجة والإصدار السابق والمستهدف).
4. إعادة المحاولة آمنة: مفتاح Idempotency لكل تقرير (الافتراضي في الحزمة `update-{release_id}-{status}`)؛ فشل يسمح بإعادة بدء بنفس الموافقة؛ نجاح يستهلكها نهائياً.
5. التحقق من سلامة الحزمة (إن وُجد download_url): مسؤولية الـ Connector محلياً قبل التنفيذ — مطابقة SHA-256 المعروضة في `available_updates`، ولا تنفيذ عند عدم المطابقة مع تقرير failed متوثق. SCC لا يدفع ملفات في v1 (§10 الحدود).

أكواد خطأ M9 الجديدة: `UPDATE_RELEASE_UNKNOWN` (404)، `UPDATE_COMPONENT_UNKNOWN` (404)، `UPDATE_NOT_APPROVED` (403)، `UPDATE_ALREADY_INSTALLED` (409) — راجع OPENAPI.yaml.

كما أن حمولة استجابة `/heartbeat` تتضمن الآن `available_updates[]` (المعرفات، الإصداران الحالي والمستهدف، القناة، الإلزامية، الملاحظات، رابط التنزيل والبصمة، حالة الموافقة) — المستهدفة في v1 كانت قائمة فارغة موثقة والآن منفذة بنطاق M9.

## 5. القائمة البيضاء المغلقة للأوامر (§7.4)

`refresh_license`, `send_diagnostics_snapshot`, `enter_maintenance`, `exit_maintenance`, `check_for_update`, `revoke_local_credentials`, `end_support_session`.

أمر `end_support_session` (M8): يصرف عند الإنهاء اليدوي الإداري للجلسة أو انتهاء مدتها تلقائياً — حمولته `{session_id, reason}` والنظام المستهدف يوقف رمز الجلسة المحلي ويتوقف عن قبول أحداثها (الرمز انتهى خادمياً أيضاً).

- أي نوع آخر يُرفض في SCC عند الإنشاء خادمياً، ويتجاهله Connector عند الاستلام.
- لا يحمل أي أمر نصاً قابلاً للتنفيذ — الحمولة بيانات وصفية ≤ 4KB.
- حالة الأمر: `pending → delivered → succeeded/failed`، و`expired` للمعلق بعد مهلة القناة (`connector_command_ttl_hours`، افتراضي 168 ساعة).

## 6. حالة الاتصال المشتقة (§6.5)

`never_connected → online ⇄ offline`.

- `online`: عند أول Handshake/Heartbeat ناجح.
- `offline`: إذا مضى أكثر من `heartbeat_interval_sec × offline_after_missed` منذ آخر نبضة — يكتشفه المكتشف المجدول **كل دقيقة** (خطة التنفيذ §11) ويكتب التحوّل مرة واحدة.
- كل تحوّل يكتب صف `connection_status_history` (إغلاق الصف الجاري بـ to_at) — الاحتفاظ سنتان.
- عدم وصول نبضة لا يثبت وحده تعطل التطبيق — الواجهة تعرض Offline مع وقت آخر اتصال (§4.10).

## 7. أكواد الأخطاء الثابتة وحالات HTTP

| الكود | HTTP | متى |
|---|---|---|
| INVALID_SIGNATURE | 401 | ترويسة شكلها خاطئ / مفتاح غير معروف / توقيع غير مطابق (رسالة موحدة لا تكشف وجود المفتاح) |
| CREDENTIAL_UNUSABLE | 401 | اعتماد revoked أو منتهي الصلاحية (إضافة موثقة ADR-021) |
| REPLAY_DETECTED | 409 | Nonce مستخدم سابقاً |
| CLOCK_SKEW | 400 | فرق الوقت تجاوز المسموح |
| MISSING_HEADERS | 400 | ترويسة ناقصة (إضافة موثقة ADR-021) |
| INSTALLATION_SUSPENDED | 403 | التثبيت suspended/expired/archived (بعد نجاح المصادقة) |
| LICENSE_EXPIRED | 403 | لا ترخيص موقّع للتثبيت عند GET /license |
| DEVICE_BLOCKED / DEVICE_LIMIT_REACHED | 403 | نقاط الأجهزة M7 (ADR-022): الجهاز المحظور لا يعيد تسجيل نفسه تلقائياً؛ الحد مفروض خادمياً عند التسجيل |
| FEATURE_NOT_ENABLED | 403 | محفوظة لنقطة features/check في مراحلها |
| RATE_LIMITED | 429 | تجاوز حد المعدل (مع Retry-After) |
| VALIDATION_ERROR | 422 | بيانات غير صالحة (تفاصيل الحقول داخل error.details) |
| NOT_FOUND | 404 | مورد غير موجود أو لا يخص التثبيت المصادق عليه |
| IDEMPOTENCY_CONFLICT | 409 | نفس مفتاح Idempotency بجسم مختلف |
| COMMAND_EXPIRED | 409 | نتيجة أمر تجاوز مهلته |
| INTERNAL_ERROR | 500 | خطأ غير متوقع (يُسجل داخلياً، لا تفاصيل للعميل) |

## 8. حزمة Connector وتطبيق العرض

- **scc/scc-connector-laravel** (packages/scc-connector-laravel): عميل `SccConnectorClient` (handshake/heartbeat/fetchLicense/pollCommands/reportCommandResult) بتوقيع تلقائي وnonce فريد لكل طلب، و`LicenseVerifier` + `Ed25519` مكوّنان نقيان للتحقق المحلي بلا شبكة ولا قاعدة بيانات. الإعدادات عبر `config/scc-connector.php` أو env (`SCC_BASE_URL`, `SCC_KEY_ID`, `SCC_SECRET`).
- **demo/target-app**: تطبيق Laravel صغير يستهلك الحزمة بأوامر `scc:handshake` / `scc:license` / `scc:heartbeat` / `scc:poll` / `scc:loop` — خطوات التشغيل في RUNBOOK.md. الاتصال عبر HTTPS/TLS فقط في الإنتاج.

## 9. حدود معروفة موثقة (§10)

1. التعليق الفوري يعمل عند أول اتصال ناجح — نظام مقطوع كلياً لا يُوقف إلا بانتهاء ترخيصه الموقّع محلياً.
2. انقطاع النبضة لا يثبت تعطل التطبيق — قد يكون شبكة/استضافة.
3. الـ nonce في الذاكرة الزمنية max(2×skew, 600s) — نافذة أوسع من الانحراف دائماً.
4. Audit يسجل أحداث القناة الحساسة (handshake، دورة الأوامر، التفعيل) بلا أسرار ولا رموز كاملة — نبضات الاتصال تُسجل في جدولها الخاص لا في Audit (حجم).
