<?php

namespace App\Connector\Actions;

use App\Connector\Services\ConnectionStatusService;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Installation;
use App\Modules\Installations\Models\InstallationCredential;
use App\Modules\Licensing\Models\License;
use App\Modules\Monitoring\Models\Heartbeat;
use App\Modules\Support\Models\SupportSession;
use App\Modules\Updates\Services\AvailableUpdatesService;
use Illuminate\Support\Facades\DB;

/**
 * تسجيل Heartbeat — POST /heartbeat (خطة التنفيذ §4.9/§4.10، مواصفات البناء §7.3):
 * - صف heartbeat جديد بكل استدعاء + تحديث الأعمدة المشتقة (last_heartbeat_at/ip/إصدار).
 * - رفع حالة الاتصال إلى online عند التحوّل (عبر ConnectionStatusService).
 * - التفعيل الآلي عند أول نبضة من pending_activation مع ترخيص صالح (§6.1).
 * - الاستجابة: حالة التثبيت، رمز الترخيص الموقّع إن تغيّر kid، معرفات الأوامر المعلقة،
 *   الفواصل الزمنية الحالية — والتحديثات المتاحة من M9 (§7.3/§8-M9).
 */
final class RecordHeartbeatAction
{
    public function __construct(
        private readonly ConnectionStatusService $connectionStatus,
        private readonly AvailableUpdatesService $availableUpdates,
    ) {}

    /**
     * @param  array<string, mixed>|null  $metrics  مقاييس محدودة الحجم (≤ 4KB)
     * @return array<string, mixed>
     */
    public function __invoke(Installation $installation, InstallationCredential $credential, array $payload, ?string $ip): array
    {
        $activated = false;

        DB::transaction(function () use ($installation, $credential, $payload, $ip, &$activated): void {
            Heartbeat::query()->create([
                'installation_id' => $installation->getKey(),
                'received_at' => now(),
                'app_version' => $payload['app_version'] ?? null,
                'connector_version' => $payload['connector_version'] ?? null,
                'health' => $payload['health'],
                'metrics' => $payload['metrics'] ?? null,
                'ip' => $ip,
            ]);

            $installation->forceFill([
                'last_heartbeat_at' => now(),
                'last_seen_ip' => $ip,
                'connector_version' => $payload['connector_version'] ?? $installation->connector_version,
            ])->save();

            if ($installation->status === 'pending_activation') {
                $activated = $this->activateIfLicensed($installation, $credential);
            }
        });

        $this->connectionStatus->markOnline($installation->refresh(), $ip);
        $installation->refresh();

        /** @var License|null $license */
        $license = $installation->currentLicense()->first();

        $licenseSection = null;

        // الرمز يعاد فقط عند تغيّر kid المعلوم لدى Connector — توفير عرض نطاق (§7.3)
        if ($license !== null && $license->signed_token !== null
            && ($payload['license_kid'] ?? null) !== $license->last_issued_token_kid) {
            $licenseSection = [
                'kid' => $license->last_issued_token_kid,
                'token' => $license->signed_token,
                'status' => $license->status,
            ];
        }

        $pendingCommandIds = DB::table('connector_commands')
            ->where('installation_id', $installation->getKey())
            ->whereIn('status', ['pending', 'delivered'])
            ->orderBy('created_at')
            ->limit(10)
            ->pluck('id');

        // جلسات الدعم النشطة لهذا التثبيت — النظام المستهدف يلتقطها انتهازياً من
        // النبضة (§7.6): هوية الموظف للعرض الداخلي (FR-SUP-008) ورمز الجلسة المستقل
        // قصير العمر — يظهر عبر القناة المصادقة حصراً أثناء النشاط.
        $activeSupportSessions = SupportSession::query()
            ->where('installation_id', $installation->getKey())
            ->where('status', SupportSession::STATUS_ACTIVE)
            ->where('expires_at', '>', now())
            ->with('agent:id,name')
            ->get()
            ->map(fn (SupportSession $session): array => [
                'id' => (string) $session->getKey(),
                'agent_name' => $session->agent?->name,
                'scopes' => $session->scopes ?? [],
                'started_at' => $session->started_at?->clone()->utc()->toIso8601String(),
                'expires_at' => $session->expires_at?->clone()->utc()->toIso8601String(),
                'remaining_seconds' => $session->remainingSeconds(),
                'session_token' => $session->session_token_encrypted,
            ])
            ->all();

        return [
            'installation' => [
                'uid' => $installation->uid,
                'status' => $installation->status,
                'connection_status' => $installation->connection_status,
            ],
            'settings' => [
                'heartbeat_interval_sec' => $installation->heartbeat_interval_sec,
                'offline_after_missed' => $installation->offline_after_missed,
            ],
            'license' => $licenseSection,
            'pending_commands' => $pendingCommandIds->all(),
            // جلسات الدعم النشطة — M8 (§7.6)
            'support_sessions' => $activeSupportSessions,
            // التحديثات المتاحة — M9 (§7.3/§4.13): الإصدارات المنشورة الأحدث
            // من إصدار النشر الحالي، مع حالة الموافقة والإلزامية المحسوبة
            'available_updates' => $this->availableUpdates->forInstallation($installation),
            'activated_on_heartbeat' => $activated,
        ];
    }

    /** تفعيل آلي شرطي — نفس شرط Handshake (§6.1). */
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
            'reason' => 'أول Heartbeat ناجح مع ترخيص صالح (§6.1)',
            'uid' => $installation->uid,
            'key_id' => $credential->key_id,
        ]);

        return true;
    }
}
