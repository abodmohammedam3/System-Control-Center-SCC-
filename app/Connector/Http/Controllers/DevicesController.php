<?php

namespace App\Connector\Http\Controllers;

use App\Connector\Http\Requests\DeviceRegisterRequest;
use App\Connector\Http\Requests\DeviceUidRequest;
use App\Connector\Support\Envelope;
use App\Modules\Devices\Actions\CheckDeviceAction;
use App\Modules\Devices\Actions\RegisterDeviceAction;
use App\Modules\Devices\Actions\UnregisterDeviceAction;

/**
 * نقاط الأجهزة على قناة Connector — مرحلة M7 (خطة التنفيذ §4.11/§8-M7،
 * مواصفات البناء §7.3): register/check/unregister على نفس مصادقة HMAC
 * ووسيط M6 (SCC-ADR-021). التثبيت يُحل من المفتاح المصادق حصراً —
 * لا installation_id من جسم الطلب. register وunregister مغيرا للحالة
 * فخلف وسيط Idempotency؛ check قراءة قرار (آخر تحديث last_seen) بلا مفتاح idempotency.
 */
final class DevicesController
{
    public function __construct(
        private readonly RegisterDeviceAction $register,
        private readonly CheckDeviceAction $check,
        private readonly UnregisterDeviceAction $unregister,
    ) {}

    public function register(DeviceRegisterRequest $request): \Illuminate\Http\JsonResponse
    {
        /** @var \App\Modules\Installations\Models\Installation $installation */
        $installation = $request->attributes->get('connector.installation');
        $keyId = (string) $request->attributes->get('connector.key_id');

        return Envelope::ok(($this->register)(
            $installation,
            $keyId,
            [
                'device_uid' => (string) $request->input('device_uid'),
                'type' => (string) $request->input('type'),
                'os_name' => $request->input('os_name'),
                'os_version' => $request->input('os_version'),
                'app_version' => $request->input('app_version'),
                'app_user_ref' => $request->input('app_user_ref'),
            ],
            $request->ip(),
        ));
    }

    public function check(DeviceUidRequest $request): \Illuminate\Http\JsonResponse
    {
        /** @var \App\Modules\Installations\Models\Installation $installation */
        $installation = $request->attributes->get('connector.installation');
        $keyId = (string) $request->attributes->get('connector.key_id');

        return Envelope::ok(($this->check)(
            $installation,
            (string) $request->input('device_uid'),
            $keyId,
        ));
    }

    public function unregister(DeviceUidRequest $request): \Illuminate\Http\JsonResponse
    {
        /** @var \App\Modules\Installations\Models\Installation $installation */
        $installation = $request->attributes->get('connector.installation');
        $keyId = (string) $request->attributes->get('connector.key_id');

        return Envelope::ok(($this->unregister)(
            $installation,
            (string) $request->input('device_uid'),
            $keyId,
        ));
    }
}
