<?php

namespace Tests\Isolation\Fixtures;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Scc\Connector\Tenancy\TenantAwareJob;

/**
 * Job الواعي بالسياق في اختبارات العزل — يتحقق أن سياق المستأجر يعبر حدود
 * التسلسل (serialize → transport → unserialize) ويكتب أرشيفاً محصوراً بالمستأجر
 * المستعاد من اللقطة — M11 (مواصفات البناء §10: «Queue Jobs تحمل سياق العميل
 * صراحة»). معرفات فقط بلا كائنات Eloquent (تعارض SerializesModels مع الـ Trait).
 */
final class IsoArchiveItemsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use TenantAwareJob;

    public function __construct(
        public readonly string $note = '',
    ) {}

    public function handle(): int
    {
        $archived = 0;

        IsoItem::query()
            ->orderBy('id')
            ->chunkById(100, function ($items) use (&$archived): void {
                foreach ($items as $item) {
                    IsoArchive::query()->create([
                        'item_name' => $item->name,
                        'item_value' => $item->value,
                    ]);
                    $archived++;
                }
            });

        return $archived;
    }
}
