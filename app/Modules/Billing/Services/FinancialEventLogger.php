<?php

namespace App\Modules\Billing\Services;

use App\Models\User;
use App\Modules\Billing\Models\FinancialEvent;
use Illuminate\Support\Facades\Auth;

/**
 * تسجيل الأحداث المالية داخل معاملة العملية نفسها (قاعدة 0.1-11).
 * للرفض المرفوض: يُكتب الحدث خارج معاملة العملية الرافضة (نمط SCC-ADR-019-10).
 */
final class FinancialEventLogger
{
    public static function log(
        string $entityType,
        string $entityId,
        string $type,
        ?User $actor = null,
        array $payload = [],
    ): FinancialEvent {
        $resolvedActor = $actor ?? Auth::user();

        return FinancialEvent::query()->create([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'type' => $type,
            'actor_id' => $resolvedActor?->getAuthIdentifier(),
            'actor_type' => $resolvedActor instanceof User ? 'user' : 'system',
            'payload' => $payload,
            'occurred_at' => now(),
        ]);
    }
}
