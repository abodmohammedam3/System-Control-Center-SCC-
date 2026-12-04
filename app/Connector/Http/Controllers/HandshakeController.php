<?php

namespace App\Connector\Http\Controllers;

use App\Connector\Actions\RecordHandshakeAction;
use App\Connector\Http\Requests\HandshakeRequest;
use App\Connector\Models\ConnectorCommand;
use App\Connector\Support\Envelope;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Licensing\Services\SigningKeyService;
use App\Modules\Settings\Services\SettingsRepository;

/**
 * POST /handshake — أول ربط (خطة التنفيذ §4.9):
 * يعيد الإعدادات الفعلية (فواصل النبضة والانقطاع وانحراف الساعة) والمفتاح العام
 * النشط للتحقق من التراخيص وملفات القائمة البيضاء للأوامر.
 */
final class HandshakeController
{
    public function __invoke(HandshakeRequest $request, RecordHandshakeAction $action)
    {
        /** @var Installation $installation */
        $installation = $request->attributes->get('connector.installation');
        /** @var InstallationCredential $credential */
        $credential = $request->attributes->get('connector.credential');

        $result = $action(
            $installation,
            $credential,
            (string) $request->input('connector_version'),
            (array) $request->input('components', []),
            (array) $request->input('environment', []),
            $request->ip(),
        );

        $installation = $result['installation'];
        $activeKey = SigningKeyService::ensureActive();

        return Envelope::ok([
            'installation' => [
                'uid' => $installation->uid,
                'status' => $installation->status,
                'activated' => $result['activated'],
            ],
            'settings' => [
                'heartbeat_interval_sec' => $installation->heartbeat_interval_sec,
                'offline_after_missed' => $installation->offline_after_missed,
                'clock_skew_sec' => (int) SettingsRepository::get('clock_skew_sec', 300),
                'api_rate_limit_per_min' => (int) SettingsRepository::get('api_rate_limit_per_min', 60),
            ],
            'license' => [
                'algorithm' => 'EdDSA',
                'kid' => $activeKey->kid,
                'public_key' => $activeKey->public_key_hex,
            ],
            'commands' => [
                'types' => ConnectorCommand::TYPES,
            ],
        ]);
    }
}
