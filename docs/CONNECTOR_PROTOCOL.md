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

### 7.1 الصيغة المنفذة فعليًا في M4 (SCC-ADR-019)

- بنية الرمز: JWS Compact — `base64url(header).base64url(payload).base64url(signature)` بترويسة `{"alg":"EdDSA","typ":"JWT","kid":"scc-…"}`.
- التوقيع: Ed25519 (تنفيذ داخلي وفق ADR-018، مُثبت بمتجهات RFC 8032) على ASCII المكون من جزأي الترويسة والمحتوى، بالمفتاح الخاص المقيم في SCC (مشفر في السكون، لا يوزع أبداً).
- الأزمنة ISO-8601 UTC (`2026-01-01T00:00:00+00:00`)، و`features[]` مفاتيح الميزات الممكنة مرتبة، و`limits{}` قد يحوي قيماً فارغة.
- كل انتقال يزيد `license_version` ويعيد التوقيع بلقطة الميزات الحالية — آخر رمز يُحفظ في `licenses.signed_token` ويرجع في `GET /license` (M6).

### 7.2 أسبقية القرار المحلي (مطبقة في LicenseVerifier — مكوّن نقي بلا شبكة/DB)

1. `revoked` في الرمز → رفض نهائي يتجاوز أي حساب زمني.
2. الوقت بعد `ends_at + grace_period_days` → `expired` محلياً حتى لو قال الرمز `suspended` (الانتهاء لا يحتاج اتصالاً — خطة التنفيذ §4.5).
3. `suspended` → منع التشغيل حتى استئناف (يصل الأمر عند أول اتصال).
4. قبل `starts_at` → `pending_start`؛ ضمن الفترة → `active`؛ بين `ends_at` ونهاية السماح → `grace` مع تحذير.
5. رفض أي ترويسة `alg` غير `EdDSA` (منع alg confusion)، وفحص ربط `installation_uid` عند المعرفة المسبقة — رفض ترخيص تثبيت آخر.

## 8. قيم مبدئية (قابلة للضبط عبر settings)

Heartbeat كل 5 دقائق؛ Offline بعد 3 فواصل؛ فرق الساعة ±300 ثانية؛ صلاحية nonce 10 دقائق؛ رابط الموافقة 24 ساعة؛ جلسة دعم افتراضي 60 دقيقة وحد أقصى 8 ساعات؛ rate limit 60/دقيقة.

## 9. خطوات اعتماد البروتوكول قبل M6

1. مراجعة أمنية لهذا المستند (خاصة التوقيع والتدوير والReplay).
2. اعتماد صيغة JWS النهائية والحقول الإلزامية.
3. توثيق النهائي في `OPENAPI.yaml` + حزمة Connector المرجعية.
