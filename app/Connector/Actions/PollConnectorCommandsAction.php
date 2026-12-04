<?php

namespace App\Connector\Actions;

use App\Connector\Models\ConnectorCommand;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Installation;
use Illuminate\Support\Facades\DB;

/**
 * سحب الأوامر المعلقة — GET /commands (Polling، خطة التنفيذ §4.7/§4.9):
 * - يعيد الأوامر القابلة للتسليم (pending/delivered بلا نتيجة بعد) الأقدم أولاً.
 * - الصف pending يتحول delivered مع delivered_at عند أول سحب (مرة واحدة، محسوبة
 *   في نفس الاستعلام الجاري) — إعادة السحب قبل تقرير النتيجة تعيد نفس الأوامر
 *   فلا يفقدها Connector التي انهارت بعد السحب (اتصال Idempotent بcommand_id).
 */
final class PollConnectorCommandsAction
{
    private const LIMIT = 10;

    /**
     * @return list<array{id: string, type: string, payload: array|null, status: string, created_at: string}>
     */
    public function __invoke(Installation $installation): array
    {
        return DB::transaction(function () use ($installation): array {
            $commands = ConnectorCommand::query()
                ->where('installation_id', $installation->getKey())
                ->whereIn('status', ConnectorCommand::DELIVERABLE_STATUSES)
                ->orderBy('created_at')
                ->limit(self::LIMIT)
                ->lockForUpdate()
                ->get();

            $fresh = $commands->filter(fn (ConnectorCommand $command): bool => $command->status === 'pending');

            if ($fresh->isNotEmpty()) {
                ConnectorCommand::query()
                    ->whereIn('id', $fresh->pluck('id'))
                    ->update(['status' => 'delivered', 'delivered_at' => now()]);

                $fresh->each(function (ConnectorCommand $command) use ($installation): void {
                    AuditLogger::logConnector('connector.command.delivered', ConnectorCommand::class, (string) $command->getKey(), [
                        'status' => 'pending',
                    ], [
                        'status' => 'delivered',
                    ], [
                        'uid' => $installation->uid,
                        'type' => $command->type,
                    ]);
                });
            }

            return $commands->map(fn (ConnectorCommand $command): array => [
                'id' => (string) $command->getKey(),
                'type' => $command->type,
                'payload' => $command->payload,
                'status' => 'delivered',
                'created_at' => $command->created_at->utc()->toIso8601String(),
            ])->all();
        });
    }
}
