<?php

namespace App\Modules\Updates\Services;

use App\Modules\Installations\Models\Deployment;
use App\Modules\Installations\Models\Installation;
use App\Modules\Releases\Models\Release;
use App\Modules\Releases\Services\Semver;
use App\Modules\Updates\Models\UpdateApproval;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * حساب «التحديثات المتاحة» لتثبيت — M9 (خطة التنفيذ §4.9/§7.3: Heartbeat يُرجع
 * «تحديثات متاحة»؛ §4.13: عرض الإصدار الحالي والمستهدف).
 * القواعد (SCC-ADR-024):
 * - الإصدارات المنشورة (released) حصراً — المسودة والمسحوب لا يظهران للقناة.
 * - لكل عملية نشر غير متقاعدة (decommissioned) في التثبيت: إصدارات مكونها
 *   الأحدث دلالياً من إصدار النشر الحالي (Semver::isNewer).
 * - إصدار النشر الحالي غير معروف (null/غير دلالي): يعرض أحدث إصدار released
 *   للمكون حصراً — لا عرض لقائمة كاملة (تجنب التشويش).
 * - حالة الموافقة الحالية لكل (تثبيت، إصدار) تُرفق مع البند — القناة تعرف
 *   ما هو معتمد وجاهز للبدء وما هو بانتظار موافقة العميل.
 * - الإلزامية الفعلية: is_mandatory أو تجاوز mandatory_after (محسوبة خادمياً).
 */
final class AvailableUpdatesService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function forInstallation(Installation $installation): array
    {
        /** @var Collection<int, Deployment> $deployments */
        $deployments = Deployment::query()
            ->where('installation_id', $installation->getKey())
            ->where('status', '!=', 'decommissioned')
            ->with('component:id,name,type,product_id')
            ->get();

        if ($deployments->isEmpty()) {
            return [];
        }

        $componentIds = $deployments->pluck('component_id')->unique()->all();

        /** @var Collection<int, Release> $releases */
        $releases = Release::query()
            ->whereIn('component_id', $componentIds)
            ->where('status', Release::STATUS_RELEASED)
            ->orderByDesc('released_at')
            ->get();

        if ($releases->isEmpty()) {
            return [];
        }

        /** @var Collection<int, UpdateApproval> $approvals */
        $approvals = UpdateApproval::query()
            ->where('installation_id', $installation->getKey())
            ->whereIn('release_id', $releases->pluck('id'))
            ->orderByDesc('created_at')
            ->get()
            ->unique(fn (UpdateApproval $approval): string => (string) $approval->release_id)
            ->keyBy(fn (UpdateApproval $approval): string => (string) $approval->release_id);

        $available = [];

        foreach ($deployments as $deployment) {
            $currentVersion = $deployment->version;

            foreach ($releases as $release) {
                if ($release->component_id !== $deployment->component_id) {
                    continue;
                }

                if (! $this->isCandidate($release->version, $currentVersion)) {
                    continue;
                }

                /** @var UpdateApproval|null $approval */
                $approval = $approvals->get((string) $release->getKey());

                $available[] = [
                    'release_id' => (string) $release->getKey(),
                    'component_id' => (string) $release->component_id,
                    'component_name' => $release->component?->name,
                    'current_version' => $currentVersion,
                    'target_version' => $release->version,
                    'channel' => $release->channel,
                    'is_mandatory' => $release->isEffectivelyMandatory(),
                    'mandatory_after' => $this->utc($release->mandatory_after),
                    'notes' => $release->notes,
                    'download_url' => $release->download_url,
                    'checksum_sha256' => $release->checksum_sha256,
                    'approval_status' => $approval?->status ?? 'none',
                    'approval_id' => $approval !== null ? (string) $approval->getKey() : null,
                ];
            }
        }

        return $available;
    }

    /**
     * هل $candidate مرشح كتحديث فوق $current؟
     * - الحالي غير معروف: المرشح الأحدث كلياً يعرض (يُستدعى للحديث فقط).
     * - الحالي غير قابل للتحليل دلالياً أو المرشح غير قابل: لا عرض (قاعدة ADR-024).
     */
    private function isCandidate(string $candidateVersion, ?string $currentVersion): bool
    {
        if ($currentVersion === null || trim($currentVersion) === '') {
            return true;
        }

        $newer = Semver::isNewer($candidateVersion, $currentVersion);

        return $newer === true;
    }

    private function utc(?Carbon $date): ?string
    {
        return $date?->clone()->utc()->toIso8601String();
    }
}
