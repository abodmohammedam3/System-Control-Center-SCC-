<?php

namespace App\Connector\Services;

use App\Modules\Installations\Models\Installation;
use App\Modules\Monitoring\Actions\RaiseAlertAction;
use App\Modules\Monitoring\Models\Alert;
use App\Modules\Monitoring\Models\ConnectionStatusHistory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * محرك حالة الاتصال المشتقة (مواصفات البناء §6.5):
 * never_connected → online ⇄ offline — التحوّل فقط يكتب صف تاريخ جديداً ويغلق
 * الصف الجاري (to_at)، ويتحدث الأعمدة المشتقة على التثبيت داخل معاملة واحدة.
 * القفل الصفّي على التثبيت يمنع سباق نبضة واصلة مع المكتشف المجدول للانقطاع.
 * سجل التاريخ نفسه هو أثر الاتصال — لا داعي لتكراره في audit_logs (SCC-ADR-021).
 * M10 — التنبيهات: «تنبيه واحد لكل تحوّل» (§6.5) — داخل نفس المعاملة: انقطاع
 * يرفع offline_detected، والعودة من offline (لا من never_connected — أول اتصال
 * ليس عودة عن انقطاع) ترفع connection_returned (SCC-ADR-025).
 */
final class ConnectionStatusService
{
    public function __construct(private readonly RaiseAlertAction $raiseAlert) {}

    /** تسجيل اتصال ناجح (Heartbeat/Handshake) — الانتقال إلى online عند التحوّل فقط. */
    public function markOnline(Installation $installation, ?string $ip, ?Carbon $at = null): bool
    {
        $at ??= Carbon::now();

        return DB::transaction(function () use ($installation, $ip, $at): bool {
            $fresh = $installation->newQuery()->whereKey($installation->getKey())->lockForUpdate()->firstOrFail();

            $fresh->forceFill(['last_heartbeat_at' => $at, 'last_seen_ip' => $ip])->save();

            if ($fresh->connection_status === 'online') {
                return false;
            }

            // العودة عن انقطاع فعلي فقط (offline → online) — أول اتصال من
            // never_connected تسجيل تاريخ دون تنبيه (SCC-ADR-025).
            $wasOffline = $fresh->connection_status === 'offline';

            $this->closeOpenRow($fresh, $at);

            ConnectionStatusHistory::query()->create([
                'installation_id' => $fresh->getKey(),
                'status' => 'online',
                'from_at' => $at,
            ]);

            $fresh->forceFill(['connection_status' => 'online'])->save();

            if ($wasOffline) {
                ($this->raiseAlert)(
                    Alert::TYPE_CONNECTION_RETURNED,
                    __('monitoring.title_returned', ['name' => $fresh->name]),
                    __('monitoring.body_returned', ['name' => $fresh->name, 'at' => $at->utc()->toDateTimeString()]),
                    $fresh,
                    ['at' => $at->utc()->toIso8601String(), 'ip' => $ip],
                );
            }

            return true;
        });
    }

    /** تسجيل انقطاع — يستدعيه المكتشف المجدول (§11: كل دقيقة). لا تحول مزدوج. */
    public function markOffline(Installation $installation, ?Carbon $at = null): bool
    {
        $at ??= Carbon::now();

        return DB::transaction(function () use ($installation, $at): bool {
            $fresh = $installation->newQuery()
                ->whereKey($installation->getKey())
                ->where('connection_status', 'online')
                ->lockForUpdate()
                ->first();

            if ($fresh === null) {
                return false; // سبق ووصل Heartbeat أو انقطع
            }

            $this->closeOpenRow($fresh, $at);

            ConnectionStatusHistory::query()->create([
                'installation_id' => $fresh->getKey(),
                'status' => 'offline',
                'from_at' => $at,
            ]);

            $fresh->forceFill(['connection_status' => 'offline'])->save();

            // تنبيه واحد لكل تحوّل (§6.5) — داخل نفس المعاملة مع التحوّل (§0.1-11)
            ($this->raiseAlert)(
                Alert::TYPE_OFFLINE_DETECTED,
                __('monitoring.title_offline', ['name' => $fresh->name]),
                __('monitoring.body_offline', ['name' => $fresh->name, 'last' => $fresh->last_heartbeat_at?->utc()->toDateTimeString()]),
                $fresh,
                [
                    'last_heartbeat_at' => $fresh->last_heartbeat_at?->utc()->toIso8601String(),
                    'offline_after_seconds' => $fresh->offlineAfterSeconds(),
                ],
            );

            return true;
        });
    }

    /** غلق الصف الجاري (to_at null) بوقت التحول. */
    private function closeOpenRow(Installation $installation, Carbon $at): void
    {
        ConnectionStatusHistory::query()
            ->where('installation_id', $installation->getKey())
            ->whereNull('to_at')
            ->update(['to_at' => $at]);
    }
}
