<?php

namespace App\Modules\Licensing\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Licensing\Models\License;
use App\Modules\Licensing\Models\LicenseEvent;
use App\Modules\Licensing\Services\LicenseSigner;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تفعيل الترخيص والانتقال draft → active مع التوقيع الرقمي (خطة التنفيذ §7، §4.8).
 * - منع الترخيص المزدوج وقت التفعيل: لا يوجد ترخيص آخر في active/grace/suspended
 *   لنفس التثبيت (المسودات لا تعتبر نشطة — منع Active مزدوج بند اختبارات M4).
 * - التفعيل يوقّع الرمز ويحفظ لقطة الميزات — التحقق المحلي لاحقًا لا يحتاج SCC.
 * - الانتقال غير المسموح يرفض ويُسجل خارج المعاملة (السجل يبقى بعد تراجع العملية).
 */
final class ActivateLicenseAction
{
    public function __invoke(?User $actor, License $license): License
    {
        $old = $license->status;

        // فحص آلة الحالة قبل المعاملة — سجلات الرفض تُكتب مستقلة حتى تبقى
        if (! in_array('active', License::TRANSITIONS[$old], true)) {
            $this->reject($actor, $license, $old, 'active', 'invalid_transition', null);

            throw ValidationException::withMessages([
                'status' => __('licensing.invalid_transition', ['from' => __('licensing.status_'.$old), 'to' => __('licensing.status_active')]),
            ]);
        }

        try {
            return DB::transaction(function () use ($actor, $license, $old): License {
                // منع ترخيص Active مزدوج للتثبيت نفسه (خطة التنفيذ §4.5)
                $duplicate = License::query()
                    ->where('installation_id', (string) $license->installation_id)
                    ->whereKeyNot($license->getKey())
                    ->whereIn('status', ['active', 'grace', 'suspended'])
                    ->exists();

                if ($duplicate) {
                    throw ValidationException::withMessages([
                        'license' => __('licensing.duplicate_active'),
                    ]);
                }

                $license->forceFill([
                    'status' => 'active',
                    'version' => 1,
                    'activated_at' => now(),
                    'grace_started_at' => null,
                    'suspended_at' => null,
                    'suspend_reason' => null,
                    'expired_at' => null,
                ])->save();

                LicenseSigner::sign($license);

                LicenseEvent::query()->create([
                    'license_id' => $license->id,
                    'type' => 'activated',
                    'actor_id' => $actor?->id,
                    'actor_type' => $actor instanceof User ? 'user' : 'system',
                    'payload' => [
                        'from' => $old,
                        'to' => 'active',
                        'version' => $license->version,
                        'kid' => $license->last_issued_token_kid,
                        'signed_at' => Carbon::now()->utc()->toIso8601String(),
                    ],
                    'occurred_at' => now(),
                ]);

                AuditLogger::log('licenses.status_changed', License::class, (string) $license->id, [
                    'status' => $old,
                ], [
                    'status' => 'active',
                    'version' => $license->version,
                    'kid' => $license->last_issued_token_kid,
                ], null, request()?->ip(), request()?->userAgent(), null, $actor);

                return $license;
            });
        } catch (ValidationException $exception) {
            // رفض داخل المعاملة — يُسجل بعد تراجعها حتى يبقى الأثر
            $this->reject($actor, $license, $old, 'active', 'duplicate_active_license', null);

            throw $exception;
        }
    }

    /** تسجيل محاولة الرفض في Audit وlicense_events — خارج معاملة العملية الرافضة. */
    private function reject(?User $actor, License $license, string $old, string $attempted, string $reason, ?array $context): void
    {
        AuditLogger::log('licenses.status_rejected', License::class, (string) $license->id, [
            'status' => $old,
        ], [
            'attempted' => $attempted,
        ], array_filter([
            'reason' => $reason,
            ...($context ?? []),
        ]), request()?->ip(), request()?->userAgent(), null, $actor);

        LicenseEvent::query()->create([
            'license_id' => $license->id,
            'type' => 'status_rejected',
            'actor_id' => $actor?->id,
            'actor_type' => $actor instanceof User ? 'user' : 'system',
            'payload' => ['from' => $old, 'attempted' => $attempted, 'reason' => $reason],
            'occurred_at' => now(),
        ]);
    }
}
