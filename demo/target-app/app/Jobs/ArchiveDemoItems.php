<?php

namespace App\Jobs;

use App\Models\DemoItem;
use App\Models\DemoItemArchive;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Scc\Connector\Tenancy\TenantAwareJob;

/**
 * Job تجريبي واعٍ بالسياق — M11 (مواصفات البناء §10: «Queue Jobs تحمل سياق العميل
 * صراحة»): يُرسل تحت سياق المستأجر فيلتقط لقطة السياق في الحمولة المُسلسلة ذاتها
 * (TenantAwareJob)، وعند التشغيل يعمل على بيانات مستأجره حصراً — أرشفة بنوده
 * عبر النطاق الإلزامي، وبلا سياق يرفض الإرسال والتشغيل معاً.
 *
 * مرّر معرفات لا كائنات Eloquent (تعارض SerializesModels مع TenantAwareJob —
 * وأفضل لبيانات المستأجرين قاعدة §0.1-10).
 */
final class ArchiveDemoItems implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use TenantAwareJob;

    public function __construct(
        public readonly int $chunkSize = 100,
    ) {}

    public function handle(): int
    {
        $archived = 0;

        // الاستعلام عبر Model محمول — النطاق الإلزامي يقيد بمفتاح السياق المستعاد
        // من اللقطة، و(إن كانت الاستراتيجية database_per_tenant) الاتصال مشتق منه.
        DemoItem::query()
            ->orderBy('id')
            ->chunkById($this->chunkSize, function ($items) use (&$archived): void {
                foreach ($items as $item) {
                    DemoItemArchive::query()->create([
                        'item_name' => $item->name,
                        'item_value' => $item->value,
                    ]);
                    $archived++;
                }
            });

        return $archived;
    }
}
