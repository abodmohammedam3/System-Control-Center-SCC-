<?php

namespace App\Modules\Devices\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Devices\Models\Device;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * إلغاء تسجيل جهاز من جهة الإدارة (خطة التنفيذ §4.11/§8-M7، §9.2):
 * active → unregistered فقط. الجهاز المحظور لا يُلغى تسجيله إدارياً —
 * مساره الوحيد فك الحظر (blocked → active) ثم الإلغاء إن لزم (§6.3)؛
 * والجهاز unregistered أصلاً يرفض بلا انتقال (عملية إدارية يقررها
 * المستخدم — خلافاً لإعادة إرسال القناة الآلية المعالجة idempotent).
 * البيانات تبقى كاملة — الإلغاء لا يمسح شيئاً (§4.11).
 * التغيير والسجل داخل معاملة واحدة (§0.1-11).
 */
final class AdminUnregisterDeviceAction
{
    public function __invoke(User $actor, Device $device, ?string $note, ?string $ip = null, ?string $userAgent = null): Device
    {
        $old = $device->status;

        if ($old !== 'active') {
            // انتقال غير مدرج — يرفض ويُسجل كمحاولة (§7 آلات الحالة)
            AuditLogger::log('devices.status_rejected', Device::class, (string) $device->getKey(), [
                'status' => $old,
            ], [
                'attempted' => 'unregistered',
            ], [
                'note' => $note,
                'installation_uid' => $device->installation?->uid,
            ], $ip, $userAgent, null, $actor);

            throw ValidationException::withMessages([
                'status' => __('devices.unregister_not_allowed', ['from' => $old]),
            ]);
        }

        return DB::transaction(function () use ($actor, $device, $note, $ip, $userAgent): Device {
            $fresh = Device::query()->findOrFail($device->getKey());

            if (! $fresh->canTransitionTo('unregistered')) {
                throw ValidationException::withMessages([
                    'status' => __('devices.unregister_not_allowed', ['from' => $fresh->status]),
                ]);
            }

            $fresh->forceFill(['status' => 'unregistered'])->save();

            AuditLogger::log('devices.unregistered', Device::class, (string) $fresh->getKey(), [
                'status' => 'active',
            ], [
                'status' => 'unregistered',
            ], [
                'installation_uid' => $fresh->installation?->uid,
                'device_uid' => $fresh->device_uid,
                'source' => 'admin',
                'note' => $note,
            ], $ip, $userAgent, null, $actor);

            return $fresh;
        });
    }
}
