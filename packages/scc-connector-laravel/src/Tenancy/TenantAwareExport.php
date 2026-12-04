<?php

namespace Scc\Connector\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * تصدير واعٍ بالسياق — خطة التنفيذ §8-M11: «Jobs وExports واعية بالسياق».
 *
 * الفكرة: التصدير يلتقط سياق المستأجر عند البناء ويحمله حتى التشغيل (يشمل حدود
 * التسلسل إن أُعيد بناؤه عبر Queue)، ويشغّل الاستعلام على اتصال المستأجر عبر
 * النماذج المحمولة (BelongsToTenant يفرض النطاق والاتصال ذاته)، ثم يكتب CSV
 * مقسّماً على دفعات (chunkById) — لا قراءة كاملة للذاكرة ولا مسار لبيانات
 * مستأجر آخر: الاستعلام بلا سياق يرفض بالاستثناء أصلاً.
 *
 * المضيف يعرّف query(): Builder على Model محمول، وmapRow() لتشكيل الصفوف.
 */
abstract class TenantAwareExport
{
    /** @var array{tenant_key: string, strategy: string, connection: ?string, label: ?string}|null لقطة السياق عند البناء. */
    protected ?array $tenant_context_snapshot = null;

    /** اللقطة تُلتقط عند البناء (تحت السياق النشط) — البناء بلا سياق يرفض فوراً. */
    public function __construct()
    {
        if (! TenantContext::active()) {
            throw new TenantContextRequiredException(sprintf(
                'Export [%s] built without an active tenant context — exports must be tenant-scoped.',
                static::class,
            ));
        }

        $this->tenant_context_snapshot = TenantContext::snapshot();
    }

    /** استعلام التصدير — على Model يحمل BelongsToTenant حصراً (يفرض النطاق والاتصال). */
    abstract protected function query(): Builder;

    /** تشكيل صف CSV من السجل — بلا أسرار نصية (قاعدة §0.1-9/10). */
    protected function mapRow(Model $model): array
    {
        return $model->toArray();
    }

    /** ترويسة أعمدة CSV — تُكتب مرة واحدة قبل الصفوف. */
    protected function header(): array
    {
        return [];
    }

    /**
     * تنفيذ التصدير — يعيد السياق من اللقطة قبل الاستعلام، يكتب CSV إلى المسار
     * المعطى (أو ملف جديد تحت storage_path('app/scc-exports'))، ويعيد النتيجة.
     */
    public function run(?string $path = null, int $chunkSize = 500): TenantExportResult
    {
        $snapshot = $this->tenant_context_snapshot;

        if ($snapshot === null) {
            throw new TenantContextRequiredException(sprintf(
                'Export [%s] has no tenant context snapshot — cannot run.',
                static::class,
            ));
        }

        $path ??= storage_path('app/scc-exports/'.date('Ymd-His').'-'.$snapshot['tenant_key'].'-'.bin2hex(random_bytes(4)).'.csv');
        $directory = dirname($path);

        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $previous = TenantContext::snapshot();
        TenantContext::restore($snapshot);

        try {
            $handle = fopen($path, 'w');

            if ($handle === false) {
                throw new \RuntimeException("Unable to open export file [{$path}].");
            }

            try {
                $header = $this->header();

                if ($header !== []) {
                    fputcsv($handle, $header);
                }

                $rows = 0;

                $this->query()->chunkById($chunkSize, function ($models) use ($handle, &$rows): void {
                    foreach ($models as $model) {
                        fputcsv($handle, $this->mapRow($model));
                        $rows++;
                    }
                });
            } finally {
                fclose($handle);
            }

            return new TenantExportResult(
                tenantKey: (string) $snapshot['tenant_key'],
                strategy: (string) $snapshot['strategy'],
                connection: $snapshot['connection'],
                path: $path,
                rowCount: $rows,
            );
        } finally {
            TenantContext::restore($previous);
        }
    }
}
