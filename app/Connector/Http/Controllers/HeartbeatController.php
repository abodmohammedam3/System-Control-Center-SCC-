<?php

namespace App\Connector\Http\Controllers;

use App\Connector\Actions\RecordHeartbeatAction;
use App\Connector\Http\Requests\HeartbeatRequest;
use App\Connector\Support\Envelope;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;

/**
 * POST /heartbeat — النبضة الدورية (خطة التنفيذ §4.9/§4.10).
 * الاستجابة وفق المواصفة §7.3: حالة التثبيت، رمز الترخيص إن تغيّر،
 * معرفات الأوامر المعلقة، التحديثات المتاحة (فارغة في v1 — نطاق M9).
 */
final class HeartbeatController
{
    public function __invoke(HeartbeatRequest $request, RecordHeartbeatAction $action)
    {
        /** @var Installation $installation */
        $installation = $request->attributes->get('connector.installation');
        /** @var InstallationCredential $credential */
        $credential = $request->attributes->get('connector.credential');

        $data = $action($installation, $credential, (array) $request->validated(), $request->ip());

        return Envelope::ok($data);
    }
}
