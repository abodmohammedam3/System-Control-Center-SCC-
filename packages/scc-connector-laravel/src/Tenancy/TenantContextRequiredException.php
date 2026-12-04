<?php

namespace Scc\Connector\Tenancy;

/**
 * رفض العمل على بيانات المستأجرين بلا سياق — مواصفات البناء §10 (النموذج المشترك):
 * «Global Scope إلزامي على كل Model خاص بعميل، مع منع الإدخال بدون tenant»،
 * و(المتطلبات المشتركة): «لا يُنفَّذ أي استعلام بدون سياق عميل محدد في Demo App».
 * الفشل مغلق دائماً — لا استعلام بلا سياق ولا صمت.
 */
final class TenantContextRequiredException extends \RuntimeException {}
