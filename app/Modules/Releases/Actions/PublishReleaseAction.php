<?php

namespace App\Modules\Releases\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Releases\Models\Release;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * نشر إصدار (draft → released) — M9 (خطة التنفيذ §4.13: «تسجيل Releases»).
 * الانتقال الوحيد المسموح من draft، ويعيّن released_at وقت النشر (UTC §0.1-13).
 * بعد النشر يصبح الإصدار مؤهلاً للعرض كتحديث متاح للتثبيتات ذات الإصدار الأقدم
 * (عرض المتاح يتطلب إصداراً منشوراً — إصدارات المسودة لا تظهر للقناة أبداً).
 */
final class PublishReleaseAction
{
    public function __invoke(
        User $actor,
        Release $release,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Release {
        if (! $release->canTransitionTo(Release::STATUS_RELEASED)) {
            throw ValidationException::withMessages([
                'status' => __('releases.transition_rejected', [
                    'from' => $release->status,
                    'to' => Release::STATUS_RELEASED,
                ]),
            ]);
        }

        return DB::transaction(function () use ($release, $actor, $ip, $userAgent): Release {
            $release->forceFill([
                'status' => Release::STATUS_RELEASED,
                'released_at' => now(),
            ])->save();

            AuditLogger::log('releases.status_changed', Release::class, (string) $release->getKey(), [
                'status' => Release::STATUS_DRAFT,
            ], [
                'status' => Release::STATUS_RELEASED,
                'released_at' => $release->released_at?->clone()->utc()->toIso8601String(),
            ], [
                'version' => $release->version,
                'channel' => $release->channel,
            ], $ip, $userAgent, null, $actor);

            return $release->refresh();
        });
    }
}
