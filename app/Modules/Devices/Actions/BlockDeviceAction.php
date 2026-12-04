<?php

namespace App\Modules\Devices\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Devices\Models\Device;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * حظر جهاز — إداري حصراً (خطة التنفيذ §4.11/§8-M7، مواصفات البناء §6.3/§9.2):
 * active → blocked بسبب إلزامي. الحظر معزول لكل جهاز — جهاز محظور واحد
 * لا يلمس بقية أجهزة التثبيت ولا حالة التثبيت نفسها (بند قبول M7).
 * الجهاز المحظور لا يعيد تسجيل نفسه تلقائياً ولا يُلغى تسجيله من القناة؛
 * العودة الوحيدة فك الحظر الإداري بصلاحية خاصة.
 * التغيير والسجل داخل معاملة واحدة (§0.1-11).
 */
final class BlockDeviceAction
{
    public function __invoke(User $actor, Device $device, string $reason, ?string $ip = null, ?string $userAgent = null): Device
    {
        $old = $device->status;

        if (! $device->canTransitionTo('blocked')) {
            // انتقال غير مدرج — يرفض ويُسجل كمحاولة (§7 آلات الحالة)
            AuditLogger::log('devices.status_rejected', Device::class, (string) $device->getKey(), [
                'status' => $old,
            ], [
                'attempted' => 'blocked',
            ], [
                'reason' => $reason,
                'installation_uid' => $device->installation?->uid,
            ], $ip, $userAgent, null, $actor);

            throw ValidationException::withMessages([
                'status' => __('devices.invalid_transition', ['from' => $old, 'to' => 'blocked']),
            ]);
        }

        return DB::transaction(function () use ($actor, $device, $reason, $ip, $userAgent): Device {
            $fresh = Device::query()->findOrFail($device->getKey());

            if (! $fresh->canTransitionTo('blocked')) {
                throw ValidationException::withMessages([
                    'status' => __('devices.invalid_transition', ['from' => $fresh->status, 'to' => 'blocked']),
                ]);
            }

            $fresh->forceFill([
                'status' => 'blocked',
                'blocked_at' => now(),
                'block_reason' => $reason,
            ])->save();

            AuditLogger::log('devices.blocked', Device::class, (string) $fresh->getKey(), [
                'status' => 'active',
            ], [
                'status' => 'blocked',
                'block_reason' => $reason,
            ], [
                'installation_uid' => $fresh->installation?->uid,
                'device_uid' => $fresh->device_uid,
                'source' => 'admin',
            ], $ip, $userAgent, null, $actor);

            return $fresh;
        });
    }
}
