# SCC — نموذج التهديدات والضوابط

> المرجع: خطة التنفيذ §10. يُحدَّث هذا الملف عند كل مرحلة ذات سطح أمني جديد (M1, M3, M4, M6, M7, M8, M12).

## 0. سطح أمني M1 (المطبق فعليًا ومختبرًا)

| التهديد (M1) | الضوابط المطبقة | الاختبار المثبت |
|---|---|---|
| تخمين كلمات المرور (Credential Stuffing) | Rate limit 10/دقيقة لكل بريد+IP + قفل مؤقت 5 فشل/15 دقيقة | `UnauthorizedAccessTest` (429)، `LoginFlowTest` (قفل) |
| تسجيل دخول بحساب معطّل | فحص status خادميًا في الوسيط والأكشن | `LoginFlowTest` |
| اختطاف جلسة مستخدم معطّل | بطلان الجلسات فورًا + وسيط user.active | `LoginFlowTest::disabled_user_session` |
| تصعيد صلاحيات ذاتي | منع تعديل أدوار/صلاحيات/حالة الذات | `AccessControlTest::admin_cannot_escalate` |
| IDOR على إدارة المستخدمين | وسيط permission لكل مسار + Deny by default | `AccessControlTest::idor` |
| وصول Support/Auditor خارج النطاق | مصفوفة أدوار صارمة | `AccessControlTest` (منع Support من إدارة المستخدمين، Auditor قراءة فقط) |
| سرقة سر TOTP | تشفير at rest + لا يظهر في أي استجابة/سجل + hidden في النموذج | `LoginFlowTest::no_plain_password` |
| إعادة استخدام رمز TOTP | last_totp_step يرفض الخطوات ≤ آخر مستخدمة | `TotpTest::verify_rejects_replayed`، `TwoFactorFlowTest` |
| تزوير TOTP | HMAC-SHA1 + hash_equals + نافذة ±1 فقط | متجهات RFC 6238 في `TotpTest` |
| إساءة رموز الاسترداد | HASHED فقط، أحادية الاستخدام، إعادة توليد بكلمة المرور | `TwoFactorFlowTest::recovery_code_once` |
| العبث بـ Audit | Append-only: استثناء عند update/delete، بلا مسارات تعديل | `AuditImmutabilityTest` |
| تسريب أسرار في Audit | تنقيح آلي متكرر للأفراد الحساسة | `AuditRedactionTest`، فحوص عدم احتواء |
| تلاعب بإعدادات النظام | قائمة مفاتيح مغلقة + حدود عددية + صلاحية خادمية | `SettingsTest` |
| Cross-site scripting | Blade escaping افتراضي + Bootstrap RTL موثق (SRI في M12) | — |

## 1. التهديدات والضوابط (خارطة المجموع — تُفعَّل في مراحلها)

| التهديد | الضوابط |
|---|---|
| سرقة Connector Secret | TLS، تخزين مشفّر، عرض السر مرة واحدة، تدوير الاعتماد مع فترة تداخل، إلغاء فوري |
| Replay للطلبات | Timestamp ±5 دقائق، Nonce فريد مع منع التكرار (10 دقائق)، `hash_equals` |
| تزوير Heartbeat | ربط الطلب بالتثبيت من Key ID المصادق عليه فقط — لا Installation ID من body |
| تبديل Installation ID | نفس الضابط السابق + تحقق مزدوج في كل endpoint |
| تزوير رابط الموافقة | توقيع أحادي الاستخدام، تخزين Hash للرمز، انتهاء 24 ساعة |
| إساءة استخدام الدعم | Scopes مغلقة، مدة قصوى، موافقة/تفويض موثق، سجل أحداث كامل |
| تصعيد الصلاحيات | Deny by default، Policies خادمية، منع منح نفسه صلاحيات، اختبار تصعيد |
| تجاوز حد الأجهزة | فرض `max_devices` خادميًا عند التسجيل |
| Tenant leakage | Global Scope إلزامي، اختبارات عزل قراءة/كتابة/علاقات/Jobs |
| العبث بـ Audit | Append-only تطبيقيًا، منع UPDATE/DELETE من صلاحيات DB الإنتاجية |
| تكرار الدفع/التحديث | Idempotency Key، مرجع فريد، منع التوزيع الزائد |
| تنزيل حزمة معدلة | SHA-256، مصدر موثوق، موافقة العميل قبل التوزيع |
| توقف SCC أو انقطاع الشبكة | القرار المحلي في Connector عبر الترخيص الموقّع وفترة السماح |

## 2. الحدود المعروفة (يجب توثيقها وعدم ادعاء عكسها)

1. لا يصل أمر فوري إلى تثبيت غير متصل تمامًا — يصل عند عودة الاتصال ما لم ينته الترخيص محليًا.
2. لا يمكن مسح جهاز عن بعد دون آلية إدارة أجهزة مستقلة.
3. Heartbeat لا يثبت سلامة كل وظائف التطبيق.
4. Audit ليس immutable مطلقًا إذا أمكن لمدير قاعدة البيانات تعديله.
5. Rollback يعتمد على آلية النشر.
6. الدعم الإداري الكامل يتطلب تكاملًا فعليًا مع التطبيق المستهدف.

## 3. ضوابط عامة مطبقة عبر المشروع

HTTPS/TLS + HSTS إنتاجيًا؛ 2FA للأدوار الحساسة؛ Argon2/Bcrypt؛ CSRF/XSS/Form Requests؛ Redaction في السجلات؛ Rate limiting؛ اختبارات IDOR وتصعيد الصلاحيات في كل مرحلة ذات صلة؛ `composer audit` في CI عند توفره.
