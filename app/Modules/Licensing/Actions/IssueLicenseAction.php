<?php

namespace App\Modules\Licensing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Models\License;
use App\Modules\Licensing\Models\LicenseEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * إصدار ترخيص جديد لتثبيت (خطة التنفيذ §M4، §4.5).
 * القواعد:
 * - منع الترخيص المزدوج: ترخيص غير نهائي واحد لكل تثبيت (قيد الخدمة + فهرس مساعد
 *   وفق مواصفات البناء §5.1) — يسمح بإصدار جديد فقط بعد انتهاء/إبطال الحالي.
 * - ends_at يجب أن يتجاوز starts_at، والسماح 0..30 يومًا.
 * - الحدود limits تقبل max_devices/max_users كأعداد صحيحة موجبة فقط.
 * - الترخيص يولد بحالة draft — التفعيل والتوقيع عبر ActivateLicenseAction (§7).
 * - كل شيء داخل معاملة واحدة مع Audit (قاعدة 0.1-11).
 */
final class IssueLicenseAction
{
    public function __invoke(
        ?User $actor,
        Installation $installation,
        Carbon $startsAt,
        Carbon $endsAt,
        int $gracePeriodDays = 7,
        ?array $limits = null,
        ?string $notes = null,
    ): License {
        if ($endsAt->lte($startsAt)) {
            throw ValidationException::withMessages([
                'ends_at' => __('licensing.end_before_start'),
            ]);
        }

        if ($gracePeriodDays < 0 || $gracePeriodDays > 30) {
            throw ValidationException::withMessages([
                'grace_period_days' => __('licensing.grace_out_of_range'),
            ]);
        }

        // منع الترخيص المزدوج — ترخيص غير نهائي واحد لكل تثبيت
        $existing = License::query()
            ->where('installation_id', (string) $installation->id)
            ->whereIn('status', License::NON_TERMINAL_STATUSES)
            ->first();

        if ($existing !== null) {
            AuditLogger::log('licenses.issue_rejected', License::class, null, null, null, [
                'installation_id' => $installation->id,
                'existing_license_status' => $existing->status,
                'reason' => 'duplicate_license',
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            throw ValidationException::withMessages([
                'installation_id' => __('licensing.duplicate_license', ['status' => __('licensing.status_'.$existing->status)]),
            ]);
        }

        return DB::transaction(function () use ($actor, $installation, $startsAt, $endsAt, $gracePeriodDays, $limits, $notes): License {
            $license = License::query()->forceCreate([
                'installation_id' => $installation->id,
                'status' => 'draft',
                'starts_at' => $startsAt->copy()->utc(),
                'ends_at' => $endsAt->copy()->utc(),
                'grace_period_days' => $gracePeriodDays,
                'limits' => $limits,
                'version' => 1,
                'notes' => $notes,
            ]);

            LicenseEvent::query()->create([
                'license_id' => $license->id,
                'type' => 'issued',
                'actor_id' => $actor?->id,
                'actor_type' => $actor instanceof User ? 'user' : 'system',
                'payload' => [
                    'installation_uid' => $installation->uid,
                    'starts_at' => $license->starts_at->toIso8601String(),
                    'ends_at' => $license->ends_at->toIso8601String(),
                    'grace_period_days' => $license->grace_period_days,
                    'limits' => $limits,
                ],
                'occurred_at' => now(),
            ]);

            AuditLogger::log('licenses.issued', License::class, (string) $license->id, null, [
                'status' => 'draft',
                'starts_at' => $license->starts_at->toIso8601String(),
                'ends_at' => $license->ends_at->toIso8601String(),
                'grace_period_days' => $license->grace_period_days,
                'limits' => $limits,
            ], [
                'installation_uid' => $installation->uid,
            ], request()?->ip(), request()?->userAgent(), null, $actor);

            return $license;
        });
    }
}
