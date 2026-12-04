<?php

namespace App\Connector\Actions;

use App\Connector\Services\ConnectionStatusService;
use App\Modules\Installations\Models\Installation;
use Illuminate\Support\Carbon;

/**
 * اكتشاف الانقطاع — مهمة مجدولة كل دقيقة (خطة التنفيذ §4.10/§11، مواصفات البناء §6.5):
 * التثبيت offline إذا مضى أكثر من heartbeat_interval_sec × offline_after_missed
 * منذ آخر Heartbeat. التحوّل مرة واحدة لكل انقطاع (حارس where status=online +
 * قفل صفّي في ConnectionStatusService)، وتنشأ صفوف تاريخ عند التحوّل فقط.
 * ملاحظة §4.10: انقطاع Heartbeat لا يثبت وحده تعطل التطبيق — الحالة تعرض
 * Offline/آخر اتصال دون ادعاء تعطل.
 */
final class DetectOfflineInstallationsAction
{
    public function __construct(private readonly ConnectionStatusService $connectionStatus) {}

    /**
     * @return array{checked: int, marked_offline: int}
     */
    public function __invoke(): array
    {
        $checked = 0;
        $markedOffline = 0;

        Installation::query()
            ->where('connection_status', 'online')
            ->whereNotNull('last_heartbeat_at')
            ->withTrashed()
            ->chunkById(200, function ($installations) use (&$checked, &$markedOffline): void {
                foreach ($installations as $installation) {
                    $checked++;

                    if ($installation->status === 'archived') {
                        continue; // الأرشيف لا يحتسب انقطاعاً جديداً
                    }

                    $deadline = $installation->last_heartbeat_at->copy()->addSeconds($installation->offlineAfterSeconds());

                    if (Carbon::now()->gt($deadline)
                        && $this->connectionStatus->markOffline($installation)) {
                        $markedOffline++;
                    }
                }
            });

        return ['checked' => $checked, 'marked_offline' => $markedOffline];
    }
}
