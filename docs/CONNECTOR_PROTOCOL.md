# SCC — بروتوكول Connector والمصادقة

> **الحالة:** مسودة أولية (M0) للمراجعة الأمنية — خطة التنفيذ §4.8 تشترط مراجعة أمنية قبل التنفيذ في M6. المصادر: خطة التنفيذ §4.7–4.9، مواصفات البناء §7.

## 1. مبادئ عامة

- كل الاتصالات Outbound HTTPS من نظام العميل إلى SCC — لا Webhook وارد إلى العميل.
- JSON فقط، مسار `/api/connector/v1`.
- استجابة موحدة: `{ "ok": true|false, "data": {}, "error": {"code","message"}, "server_time": "ISO-8601 UTC" }`.
- Connector لا يفترض وجود Cron أو Queue Worker لدى العميل — Heartbeat انتهازياً عند طلبات التطبيق + Polling.

## 2. وظيفتا توقيع منفصلتان

| الغرض | الخوارزمية | المفتاح |
|---|---|---|
| مصادقة طلبات Connector → SCC | HMAC-SHA256 | سر خاص بكل تثبيت (يُعرض مرة واحدة عند الإنشاء/التدوير) |
| توقيع التراخيص SCC → Connector | Ed25519 (EdDSA/JWS) | الخاص يبقى في SCC فقط؛ العام يوزع مع Connector؛ دعم `kid` للتدوير |

## 3. ترويسات المصادقة

| الترويسة | المعنى |
|---|---|
| X-SCC-Key-Id | معرف بيانات اعتماد التثبيت |
| X-SCC-Timestamp | وقت الطلب UTC (ثوانٍ) |
| X-SCC-Nonce | قيمة عشوائية فريدة لكل طلب |
| X-SCC-Signature | HMAC-SHA256 على: method + path + timestamp + nonce + sha256(body) |
| X-SCC-Idempotency-Key | اختياري للعمليات المغيرة للحالة |

**القواعد:** رفض الطلب عند فرق ساعة > ±5 دقائق؛ حفظ nonce ضمن `api_nonces` لمدة 10 دقائق ورفض أي تكرار؛ مقارنة التوقيع بـ `hash_equals`؛ ربط كل طلب بالتثبيت من `key_id` فقط ولا يُقبل `installation_id` من جسم الطلب؛ Idempotency للعمليات المغيرة.

## 4. Endpoints الأولية

```text
POST /handshake                     أول ربط: تعريف Connector وإرجاع الإعدادات والمفتاح العام
POST /heartbeat                     حالة دورية: ترجع حالة التثبيت/الترخيص/الأوامر/التحديثات
GET  /license                       جلب أحدث ترخيص موقّع (Signed License Token)
POST /devices/register              تسجيل جهاز مع فرض الحدود والحظر
POST /devices/check                 تحقق خادمي من حالة جهاز قبل العمليات المحمية
POST /devices/unregister            إلغاء تسجيل جهاز
POST /features/check                التحقق من تفعيل ميزة (للحالات الحرجة)
GET  /commands                      سحب الأوامر المعلقة (Polling)
POST /commands/{id}/result          إبلاغ نتيجة أمر
POST /updates/report                الإبلاغ عن بدء/نجاح/فشل تحديث
GET  /support/session/{id}          حالة جلسة الدعم وصلاحياتها المتبقية
POST /support/session/{id}/events   تسجيل عمليات جلسة الدعم
```

## 5. أكواد الأخطاء الثابتة

`INVALID_SIGNATURE`, `REPLAY_DETECTED`, `CLOCK_SKEW`, `INSTALLATION_SUSPENDED`, `LICENSE_EXPIRED`, `DEVICE_BLOCKED`, `DEVICE_LIMIT_REACHED`, `FEATURE_NOT_ENABLED`, `RATE_LIMITED`.

Rate limit ابتدائي: 60 طلب/دقيقة لكل key_id — قابل للضبط والاختبار.

## 6. الأوامر المسموحة (قائمة بيضاء مغلقة)

`refresh_license`, `send_diagnostics_snapshot`, `enter_maintenance`, `exit_maintenance`, `check_for_update`, `revoke_local_credentials`, `end_support_session`.

أي نوع آخر يُرفض عند الإنشاء في SCC ويتجاهله Connector عند الاستلام. لا يحمل أي أمر نصًا قابلاً للتنفيذ. الأوامر Idempotent بـ `command_id`.

## 7. الترخيص الموقّع (Signed License Token)

JWS بخوارزمية EdDSA (Ed25519) يحمل: `installation_uid`, `product`, `status`, `starts_at`, `ends_at`, `grace_period_days`, `features[]`, `limits{}`, `license_version`, `issued_at`, `kid`.

القرار المحلي في Connector: ساري → تشغيل كامل؛ بعد `ends_at` وضمن السماح → تشغيل مع تحذير؛ بعد السماح → وضع مقيّد/إيقاف حسب سياسة المنتج؛ **انقطاع الاتصال وحده لا يوقف النظام قبل نهاية السماح**.

## 8. قيم مبدئية (قابلة للضبط عبر settings)

Heartbeat كل 5 دقائق؛ Offline بعد 3 فواصل؛ فرق الساعة ±300 ثانية؛ صلاحية nonce 10 دقائق؛ رابط الموافقة 24 ساعة؛ جلسة دعم افتراضي 60 دقيقة وحد أقصى 8 ساعات؛ rate limit 60/دقيقة.

## 9. خطوات اعتماد البروتوكول قبل M6

1. مراجعة أمنية لهذا المستند (خاصة التوقيع والتدوير والReplay).
2. اعتماد صيغة JWS النهائية والحقول الإلزامية.
3. توثيق النهائي في `OPENAPI.yaml` + حزمة Connector المرجعية.
