<?php

namespace App\Connector\Actions;

use App\Connector\Services\ConnectionStatusService;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Licensing\Models\License;
use Illuminate\Support\Facades\DB;

/**
 * أول ربط (Handshake) — POST /handshake (خطة التنفيذ §4.9):
 * تعريف Connector (إصداره ومكوناته وبيئة محدودة الحقول) وتخزينه على التثبيت،
 * والتفعيل الآلي للتثبيت pending_activation عند وجود ترخيص صالح
 * (مواصفات البناء §6.1: «وجود ترخيص صالح + أول Heartbeat/ربط ناجح»).
 * التفعيل عبر آلة الحالة فقط — انتقال مسجل pending_activation → active.
 */
final class RecordHandshakeAction
{
    /**
     * بيانات البيئة المسموح تخزينها — قائمة مغلقة تقلل جمع البيانات (§8 الخصوصية).
     *
     * @var list<string>
     */
    public const ENVIRONMENT_KEYS = ['php_version', 'os', 'os_version', 'hostname', 'app_env'];

    public function __construct(private readonly ConnectionStatusService $connectionStatus) {}

    /**
     * @param  list<array{name: string, type: string, version?: string|null}>  $components
     * @param  array<string, mixed>  $environment
     * @return array{installation: Installation, activated: bool}
     */
    public function __invoke(Installation $installation, InstallationCredential $credential, string $connectorVersion, array $components, array $environment, ?string $ip): array
    {
        $environment = array_intersect_key($environment, array_flip(self::ENVIRONMENT_KEYS));

        $activated = false;

        DB::transaction(function () use ($installation, $credential, $connectorVersion, $components, $environment, &$activated): void {
            $installation->forceFill([
                'connector_version' => $connectorVersion,
                'connector_components' => $components,
                'environment_meta' => $environment,
                'handshake_at' => now(),
            ])->save();

            AuditLogger::logConnector('connector.handshake', Installation::class, (string) $installation->getKey(), null, [
                'connector_version' => $connectorVersion,
                'components_count' => count($components),
            ], [
                'key_id' => $credential->key_id,
            ]);

            if ($installation->status === 'pending_activation') {
                $activated = $this->activateIfLicensed($installation, $credential);
            }
        });

        // الاتصال الناجح يرفع الحالة إلى online (خارج معاملة التفعيل — تاريخ مستقل)
        $this->connectionStatus->markOnline($installation->refresh(), $ip);

        return ['installation' => $installation->refresh(), 'activated' => $activated];
    }

    /** تفعيل آلي شرطي: ترخيص فعّال active/grace فقط (§6.1). */
    private function activateIfLicensed(Installation $installation, InstallationCredential $credential): bool
    {
        /** @var License|null $license */
        $license = $installation->currentLicense()->first();

        if ($license === null || ! in_array($license->status, ['active', 'grace'], true)) {
            return false;
        }

        $old = $installation->status;
        $installation->forceFill([
            'status' => 'active',
            'activated_at' => $installation->activated_at ?? now(),
            'suspended_at' => null,
            'suspend_reason' => null,
            'maintenance_started_at' => null,
            'maintenance_until' => null,
            'maintenance_reason' => null,
        ])->save();

        AuditLogger::logConnector('installations.status_changed', Installation::class, (string) $installation->getKey(), [
            'status' => $old,
        ], [
            'status' => 'active',
        ], [
            'reason' => 'أول ربط ناجح عبر Connector مع ترخيص صالح (§6.1)',
            'uid' => $installation->uid,
            'key_id' => $credential->key_id,
        ]);

        return true;
    }
}
