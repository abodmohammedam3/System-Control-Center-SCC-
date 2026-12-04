<?php

namespace App\Connector\Actions;

use App\Connector\Models\ConnectorCommand;
use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Installation;
use App\Modules\Settings\Services\SettingsRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * طلب أمر Connector من لوحة الإدارة — القائمة البيضاء المغلقة (§4.7، مواصفات البناء §7.4):
 * - النوع من ConnectorCommand::TYPES حصراً؛ أي نوع آخر يُرفض خادمياً.
 * - payload JSON بيانات وصفية فقط ≤ 4KB — لا نصوص قابلة للتنفيذ بحكم القائمة البيضاء
 *   والحد الحجمي معاً.
 * - مهلة انتظار قبل اعتبار الأمر expired (إعداد connector_command_ttl_hours، افتراضي 168).
 * - idempotency_key اختياري فريد لكل تثبيت — يمنع ازدواج إنشاء الأمر ذاته.
 */
final class QueueConnectorCommandAction
{
    public const MAX_PAYLOAD_JSON_BYTES = 4096;

    public function __invoke(User $actor, Installation $installation, string $type, ?array $payload, ?string $idempotencyKey): ConnectorCommand
    {
        if (! in_array($type, ConnectorCommand::TYPES, true)) {
            throw ValidationException::withMessages([
                'type' => __('connector.command_type_not_allowed'),
            ]);
        }

        $payloadJson = $payload === null ? null : (string) json_encode($payload, JSON_UNESCAPED_UNICODE);

        if ($payloadJson !== null && strlen($payloadJson) > self::MAX_PAYLOAD_JSON_BYTES) {
            throw ValidationException::withMessages([
                'payload' => __('connector.command_payload_too_large'),
            ]);
        }

        $ttlHours = max(1, (int) SettingsRepository::get('connector_command_ttl_hours', 168));

        return DB::transaction(function () use ($actor, $installation, $type, $payload, $idempotencyKey, $ttlHours): ConnectorCommand {
            $command = ConnectorCommand::query()->create([
                'installation_id' => $installation->getKey(),
                'type' => $type,
                'payload' => $payload,
                'status' => 'pending',
                'idempotency_key' => $idempotencyKey !== '' ? $idempotencyKey : null,
                'created_by' => $actor->getAuthIdentifier(),
                'expires_at' => now()->addHours($ttlHours),
            ]);

            AuditLogger::log('connector.command.queued', ConnectorCommand::class, (string) $command->getKey(), null, [
                'type' => $type,
                'status' => 'pending',
            ], [
                'uid' => $installation->uid,
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            return $command;
        });
    }
}
