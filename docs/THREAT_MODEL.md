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

## 0.م4 سطح أمني M4 (المطبق فعليًا ومختبرًا)

| التهديد (M4) | الضوابط المطبقة | الاختبار المثبت |
|---|---|---|
| تزوير رمز الترخيص (Forged Token) | توقيع Ed25519 على كامل محتوى الرمز — أي تعديل محتوى أو توقيع يرفض | `LicenseTokenTest::tampered_token_is_rejected`، `foreign_signing_key_is_rejected` |
| تعديل ادعاءات الرمز بعد التوقيع (e.g. grace=3650) | JWS Compact موقّع — إعادة تسلسل المحتوى تكسر التوقيع | `LicenseTokenTest::tampered_token_is_rejected` |
| استخدام ترخيص تثبيت آخر (تبديل UID) | فحص ربط اختياري `expectedInstallationUid` في LicenseVerifier + الربط بالتثبيت من DB عند الحكم الخادمي | `LicenseTokenTest::license_of_another_installation_is_rejected_by_binding_check` |
| alg confusion (HS256 بدل EdDSA) | رفض أي `alg` غير `EdDSA` خادمياً | `LicenseTokenTest::malformed_tokens_and_wrong_algorithm_are_rejected` |
| مَسّبة التوقيع (Signature Malleability) | شرط RFC 8032: `S < L` مرفوض قبل أي حساب | `Ed25519Test` (متجهات RFC الرسمية) |
| سرقة مفتاح التوقيع الخاص | مشفر في السكون (encrypted cast)، لا يظهر في أي استجابة أو Audit (تنقيح AuditLogger)، لا مسار HTTP للمفاتيح | فحص عدم احتواء في `LicenseLifecycleTest`، لا مسارات |
| فقدان قدرة التوقيع | لا حذف لمفاتيح التوقيع — الاعتقاد فقط (retired)؛ النسخ الاحتياطي المشفر موثق في RUNBOOK §10 | توثيق — تنفيذ Backup كامل في M12 |
| الترخيص المزدوج لنفس التثبيت | فحص خدمة في الإصدار والتفعيل + فهرس مساعد — الرفض يُسجل | `LicenseStateMachineTest::duplicate_*` |
| التلاعب بحالة الترخيص عبر HTTP | آلة الحالة عبر Actions فقط، انتقالات مسجلة فقط، رفض التلاعب يُسجل خارج المعاملة | `LicenseStateMachineTest::unregistered_transitions_are_rejected_and_audited` |
| تجاوز الميزات من واجهة (Privilege Escalation) | صلاحية `installations.features` خادمية + رفض ميزة منتج آخر | `InstallationFeatureOverridesTest::override_requires_permission`, `override_for_feature_of_another_product_is_rejected` |
| رفع حدود الاستخدام (limits) | قائمة مفاتيح مغلقة `max_devices/max_users`، أعداد صحيحة موجبة فقط، تدخل الرمز الموقّع فلا تعدل محلياً | `StoreLicenseRequest` + `LicenseStateMachineTest::limits_are_validated_at_issue` |
| استهلاك السماح غير المنضبط | سقف 30 يوماً لفترة السماح + عتبات تنبيه 30/14/7/1 مرة واحدة لكل عتبة | `LicenseStateMachineTest::expiry_warnings_fire_once_per_threshold` |
| Replay رمز ترخيص قديم بعد الإبطال | الإبطال يعيد التوقيع بحالة revoked؛ القرار المحلي يرفضه فوراً؛ الكشف عند أول اتصال (قيد موثق: نظام منقطع تماماً ينتهي بالوقت بعد السماح) | `LicenseTokenTest::suspended_and_revoked_claims_change_the_local_decision` |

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
