<?php

namespace App\Connector\Actions;

use App\Connector\Models\ConnectorCommand;
use App\Modules\Settings\Services\SettingsRepository;
use Illuminate\Support\Facades\DB;

/**
 * تنظيف بيانات القناة — مهمة مجدولة يومياً (خطة التنفيذ §11، §4.10):
 * - api_nonces المنتهية (حياة ≤ ساعتين في أقصى ضبط) — حذف.
 * - idempotency_records بعد 24 ساعة — حذف.
 * - heartbeats وفق سياسة الاحتفاظ (إعداد heartbeats_retention_days، افتراضي 90).
 * - connection_status_history المغلق بعد سنتين (احتفاظ §4.10 — ثابت موثق).
 * - connector_commands المعلق بعد مهلة القناة يتحول expired (لا حذف — أثره للتدقيق).
 */
final class CleanupConnectorDataAction
{
    /** احتفاظ تاريخ الاتصال — سنتان وفق خطة التنفيذ §4.10. */
    public const CONNECTION_HISTORY_RETENTION_DAYS = 730;

    /**
     * @return array{nonces: int, idempotency: int, heartbeats: int, history: int, commands_expired: int}
     */
    public function __invoke(): array
    {
        $heartbeatRetentionDays = max(30, (int) SettingsRepository::get('heartbeats_retention_days', 90));

        $nonces = DB::table('api_nonces')->where('expires_at', '<', now())->delete();
        $idempotency = DB::table('idempotency_records')->where('expires_at', '<', now())->delete();

        $heartbeats = 0;
        $historyCount = 0;

        DB::table('heartbeats')
            ->where('received_at', '<', now()->subDays($heartbeatRetentionDays))
            ->orderBy('received_at')
            ->limit(5000)
            ->each(function ($row) use (&$heartbeats): void {
                DB::table('heartbeats')->where('id', $row->id)->delete();
                $heartbeats++;
            });

        $history = DB::table('connection_status_history')
            ->whereNotNull('to_at')
            ->where('to_at', '<', now()->subDays(self::CONNECTION_HISTORY_RETENTION_DAYS))
            ->orderBy('to_at')
            ->limit(5000)
            ->each(function ($row) use (&$historyCount): void {
                DB::table('connection_status_history')->where('id', $row->id)->delete();
                $historyCount++;
            });

        $commandsExpired = ConnectorCommand::query()
            ->whereIn('status', ConnectorCommand::DELIVERABLE_STATUSES)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired']);

        return [
            'nonces' => $nonces,
            'idempotency' => $idempotency,
            'heartbeats' => $heartbeats,
            'history' => $historyCount,
            'commands_expired' => $commandsExpired,
        ];
    }
}
