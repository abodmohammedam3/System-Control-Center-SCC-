<?php

namespace Scc\Connector\Tenancy;

/**
 * محاولة كتابة/تعديل لحذف لبيانات مستأجر آخر أو تعارض بين السياق وtenant_id
 * الصريح على السجل — مهد §10 «Tenant leakage». الرفض خادمياً في الحزمة قبل
 * الوصول إلى قاعدة البيانات، ولا يُعتمد على الواجهة.
 */
final class TenantIsolationViolationException extends \RuntimeException {}
