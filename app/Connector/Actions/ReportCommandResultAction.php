<?php

namespace App\Connector\Actions;

use App\Connector\Models\ConnectorCommand;
use App\Connector\Support\ConnectorError;
use App\Connector\Support\ConnectorException;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Installation;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * تقرير نتيجة أمر — POST /commands/{id}/result (مواصفات البناء §7.4):
 * - الأمر يجب أن يخص التثبيت المصادَق عليه (الربط من key_id لا من الجسم).
 * - Idempotent بحكم الحالة: أمر نهائي (succeeded/failed/expired) يعيد حالته
 *   دون تغيير أو ازدواج Audit — بند اختبارات M6 «تكرار أمر».
 * - الأمر الذي انتهت مهلته يتحول expired في معاملة مستقلة (أثر ثابت للتدقيق)
 *   ثم يُرفض تقرير النتيجة بـ COMMAND_EXPIRED.
 */
final class ReportCommandResultAction
{
    /**
     * @param  array<string, mixed>|null  $result  تفاصيل مختصرة ≤ 4KB
     * @return array{command: ConnectorCommand, idempotent_replay: bool}
     */
    public function __invoke(Installation $installation, string $commandId, string $status, ?array $result): array
    {
        $this->expireIfStale($installation, $commandId);

        return DB::transaction(function () use ($installation, $commandId, $status, $result): array {
            /** @var ConnectorCommand|null $command */
            $command = ConnectorCommand::query()
                ->where('installation_id', $installation->getKey())
                ->whereKey($commandId)
                ->lockForUpdate()
                ->first();

            if ($command === null) {
                // لا كشف عن وجود أمر تثبيت آخر — نفس سلوك NOT_FOUND
                $notFound = new ModelNotFoundException;
                $notFound->setModel(ConnectorCommand::class, [$commandId]);

                throw $notFound;
            }

            if (in_array($command->status, ConnectorCommand::TERMINAL_STATUSES, true)) {
                return ['command' => $command, 'idempotent_replay' => true];
            }

            $old = $command->status;
            $command->forceFill([
                'status' => $status,
                'result' => $result,
                'result_at' => now(),
            ])->save();

            AuditLogger::logConnector('connector.command.result', ConnectorCommand::class, (string) $command->getKey(), [
                'status' => $old,
            ], [
                'status' => $status,
            ], [
                'uid' => $installation->uid,
                'type' => $command->type,
            ]);

            return ['command' => $command, 'idempotent_replay' => false];
        });
    }

    /** أمر انتهت مهلته قبل التقرير: تحوّل موثق في معاملة مستقلة ثم رفض. */
    private function expireIfStale(Installation $installation, string $commandId): void
    {
        $expired = DB::transaction(function () use ($installation, $commandId): ?ConnectorCommand {
            /** @var ConnectorCommand|null $command */
            $command = ConnectorCommand::query()
                ->where('installation_id', $installation->getKey())
                ->whereKey($commandId)
                ->whereIn('status', ConnectorCommand::DELIVERABLE_STATUSES)
                ->whereNotNull('expires_at')
                ->where('expires_at', '<', now())
                ->lockForUpdate()
                ->first();

            if ($command === null) {
                return null;
            }

            $old = $command->status;
            $command->forceFill(['status' => 'expired'])->save();

            AuditLogger::logConnector('connector.command.expired', ConnectorCommand::class, (string) $command->getKey(), [
                'status' => $old,
            ], [
                'status' => 'expired',
            ], [
                'uid' => $installation->uid,
                'type' => $command->type,
            ]);

            return $command;
        });

        if ($expired !== null) {
            throw new ConnectorException(
                ConnectorError::CommandExpired,
                'انتهت مهلة الأمر قبل وصول النتيجة.',
            );
        }
    }
}
