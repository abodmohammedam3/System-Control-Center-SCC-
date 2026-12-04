<?php

namespace App\Modules\Audit\Services;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * مسجّل التدقيق المركزي:
 * - يكتب صفوفاً جديدة فقط (Append-only) داخل معاملة قاعدة البيانات نفسها للعملية الحساسة.
 * - ينقّح الحقول الحساسة (كلمات المرور، الأسرار، الرموز) من القيم القديمة/الجديدة والسياق.
 */
final class AuditLogger
{
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'secret',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'recovery_codes',
        'token',
        'remember_token',
        'authorization',
        'credentials',
        'key',
        'session',
    ];

    public static function log(
        string $action,
        ?string $entityType = null,
        ?string $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?array $context = null,
        ?string $ip = null,
        ?string $userAgent = null,
        ?string $supportSessionId = null,
        ?User $actorOverride = null,
    ): AuditLog {
        $actor = $actorOverride ?? Auth::user();
        $actorType = 'system';

        if ($actor instanceof User) {
            $actorType = 'user';
        }

        return DB::transaction(function () use ($action, $entityType, $entityId, $oldValues, $newValues, $context, $ip, $userAgent, $supportSessionId, $actorType, $actor): AuditLog {
            return AuditLog::query()->create([
                'occurred_at' => now(),
                'actor_type' => $actorType,
                'actor_id' => $actor?->getAuthIdentifier(),
                'support_session_id' => $supportSessionId,
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'old_values' => self::redact($oldValues),
                'new_values' => self::redact($newValues),
                'context' => self::redact($context),
                'ip' => $ip,
                'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 512) : null,
            ]);
        });
    }

    /**
     * تسجيل أحداث Connector — الممثل نوعه connector (§5): الهوية النظامية للتثبيت
     * تُحمل عبر entity (Installation + ULID) والسياق، بينما actor_id يبقى null
     * لأن العمود عددي لمستخدمي SCC. لا تمر عبر هنا أسرار ولا رموز كاملة.
     * $supportSessionId يربط أحداث جلسات الدعم بسجلها في Audit (§4.14، §7.6).
     */
    public static function logConnector(
        string $action,
        string $entityType,
        string $entityId,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?array $context = null,
        ?string $supportSessionId = null,
    ): AuditLog {
        return DB::transaction(function () use ($action, $entityType, $entityId, $oldValues, $newValues, $context, $supportSessionId): AuditLog {
            return AuditLog::query()->create([
                'occurred_at' => now(),
                'actor_type' => 'connector',
                'actor_id' => null,
                'support_session_id' => $supportSessionId,
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'old_values' => self::redact($oldValues),
                'new_values' => self::redact($newValues),
                'context' => self::redact($context),
                'ip' => request()?->ip(),
                'user_agent' => null,
            ]);
        });
    }

    /**
     * تنقيح متكرر: أي مفتاح حساس يستبدل قيمته بـ [REDACTED] على أي عمق.
     */
    public static function redact(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $result = [];

        foreach ($values as $key => $value) {
            if (in_array(strtolower((string) $key), self::SENSITIVE_KEYS, true)) {
                $result[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $result[$key] = self::redact($value);

                continue;
            }

            $result[$key] = $value;
        }

        return $result;
    }
}
