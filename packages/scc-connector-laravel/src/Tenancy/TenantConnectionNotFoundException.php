<?php

namespace Scc\Connector\Tenancy;

/**
 * فشل مغلق عند طلب اتصال مستأجر غير معيّن في الإعدادات (TenantConnectionResolver) —
 * مواصفات البناء §10 (قاعدة لكل مستأجر): «وجود آلية اختيار اتصال حسب التثبيت».
 * لا سقوط صامت على الاتصال المشترك أبداً — الاتصال الخاطئ أشد من رفض الطلب.
 */
final class TenantConnectionNotFoundException extends \RuntimeException {}
