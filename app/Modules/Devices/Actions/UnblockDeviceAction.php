<?php

namespace App\Modules\Devices\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Devices\Models\Device;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * فك حظر جهاز — إداري بصلاحية خاصة (devices.unblock) حصراً
 * (مواصفات البناء §6.3 «فك الحظر بصلاحية خاصة»، §9.2 بسبب إلزامي):
 * blocked → active هو الانتقال الوحيد للخروج من الحظر. السبب إلزامي
 * موثقاً في Audit. حقول الحظر الحالية (blocked_at/block_reason) تُنظّف
 * عند الفك — الأثر التاريخي الكامل في Audit لا في صف الحالة (ADR-022).
 * التغيير والسجل داخل معاملة واحدة (§0.1-11).
 */
final class UnblockDeviceAction
{
    public function __invoke(User $actor, Device $device, string $reason, ?string $ip = null, ?string $userAgent = null): Device
    {
        $old = $device->status;

        if (! $device->canTransitionTo('active')) {
            // فقط blocked → active من هنا — أي حالة أخرى انتقال غير مدرج
            AuditLogger::log('devices.status_rejected', Device::class, (string) $device->getKey(), [
                'status' => $old,
            ], [
                'attempted' => 'unblocked',
            ], [
                'reason' => $reason,
                'installation_uid' => $device->installation?->uid,
            ], $ip, $userAgent, null, $actor);

            throw ValidationException::withMessages([
                'status' => __('devices.invalid_transition', ['from' => $old, 'to' => 'active']),
            ]);
        }

        return DB::transaction(function () use ($actor, $device, $reason, $ip, $userAgent): Device {
            $fresh = Device::query()->findOrFail($device->getKey());

            if ($fresh->status !== 'blocked') {
                throw ValidationException::withMessages([
                    'status' => __('devices.invalid_transition', ['from' => $fresh->status, 'to' => 'active']),
                ]);
            }

            $fresh->forceFill([
                'status' => 'active',
                'blocked_at' => null,
                'block_reason' => null,
            ])->save();

            AuditLogger::log('devices.unblocked', Device::class, (string) $fresh->getKey(), [
                'status' => 'blocked',
                'block_reason' => $device->block_reason,
            ], [
                'status' => 'active',
                'unblock_reason' => $reason,
            ], [
                'installation_uid' => $fresh->installation?->uid,
                'device_uid' => $fresh->device_uid,
                'source' => 'admin',
            ], $ip, $userAgent, null, $actor);

            return $fresh;
        });
    }
}
