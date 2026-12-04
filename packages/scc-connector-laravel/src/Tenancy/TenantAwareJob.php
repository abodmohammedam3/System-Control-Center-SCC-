<?php

namespace Scc\Connector\Tenancy;

/**
 * Job واعٍ بالسياق — مواصفات البناء §10 (المتطلبات المشتركة): «Queue Jobs تحمل
 * سياق العميل صراحة»، وخطة التنفيذ §8-M11: «Jobs وExports واعية بالسياق».
 *
 * الفكرة: عند الإرسال تحت سياق نشط تُلتقط لقطة السياق في الحمولة المُسلسلة ذاتها
 * (serialize → transport → unserialize)، وعند التشغيل يُعاد تفعيل السياق قبل أي
 * عمل — فلا يعمل Job على مستأجر آخر ولا على بلا سياق (الاستعلامات المحمولة ترفض
 * بالاستثناء أصلاً، وهذه طبقة إضافية تمنع الوصول إلى هناك).
 *
 * - إرسال بلا سياق نشط: يرفض عند __serialize (لا Job بلا سياق من الأساس).
 * - لقطة مفقودة عند التشغيل (عبث يدوي بالحمولة): يرفض عند __unserialize — لا صمت.
 *
 * تنبيه تركيب: هذا الـ Trait يعرّف __serialize()/__unserialize() — لا يجمعه مع
 * SerializesModels في الـ Job ذاته (تعارض Trait فادح). الموجه: مرّر معرفات
 * (id/uid) لا كائنات Eloquent في الـ Jobs الواعية بالسياق، وهو أصلاً الأفضل
 * لبيانات المستأجرين (لا تسريب كائنات كاملة في الحمولة — قاعدة §0.1-10).
 */
trait TenantAwareJob
{
    /** @var array{tenant_key: string, strategy: string, connection: ?string, label: ?string}|null لقطة السياق المحمولة في الحمولة. */
    public ?array $tenant_context_snapshot = null;

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        $data = get_object_vars($this);

        if (($data['tenant_context_snapshot'] ?? null) === null && TenantContext::active()) {
            $data['tenant_context_snapshot'] = TenantContext::snapshot();
        }

        if (($data['tenant_context_snapshot'] ?? null) === null) {
            throw new TenantContextRequiredException(sprintf(
                'Job [%s] dispatched without an active tenant context — tenant-aware jobs must carry customer context explicitly.',
                static::class,
            ));
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function __unserialize(array $data): void
    {
        // فحص اللقطة قبل أي إسناد — فشل مغلق بلا آثار جانبية على الكائن.
        $snapshot = $data['tenant_context_snapshot'] ?? null;

        if (! is_array($snapshot)) {
            throw new TenantContextRequiredException(sprintf(
                'Job [%s] arrived without a tenant context snapshot — the queue payload was tampered or built outside the tenant-aware flow.',
                static::class,
            ));
        }

        foreach ($data as $key => $value) {
            if ($key === 'tenant_context_snapshot') {
                continue;
            }

            $this->{$key} = $value;
        }

        $this->tenant_context_snapshot = $snapshot;
        TenantContext::restore($snapshot);
    }

    /** مفتاح المستأجر المحمول مع الـ Job — للقراءة الآمنة داخل handle(). */
    public function tenantKey(): string
    {
        return (string) ($this->tenant_context_snapshot['tenant_key'] ?? TenantContext::requireTenantKey());
    }
}
