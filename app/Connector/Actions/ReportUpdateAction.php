<?php

namespace App\Connector\Actions;

use App\Connector\Support\ConnectorError;
use App\Connector\Support\ConnectorException;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Deployment;
use App\Modules\Installations\Models\Installation;
use App\Modules\Releases\Models\Release;
use App\Modules\Updates\Models\DeploymentReleaseHistory;
use App\Modules\Updates\Models\UpdateApproval;
use App\Modules\Updates\Models\UpdateReport;
use Illuminate\Support\Facades\DB;

/**
 * تسجيل تقرير تحديث من القناة — POST /updates/report — M9
 * (خطة التنفيذ §4.9/§4.13/§8-M9؛ مواصفات البناء §5 FR-REL-004/005).
 *
 * القاعدة الحاكمة (بند قبول M9): «لا يبدأ تحديث دون موافقة موثقة — لا تثبيت صامت»:
 * - أي تقرير started/succeeded يشرط موافقة معتمدة (approved) داخل مهلتها
 *   وغير مستهلكة لنفس (التثبيت، الإصدار) — وإلا UPDATE_NOT_APPROVED.
 * - تقرير failed لا يشترط موافقة (فشل محاول بدء متوثق لا ينفذ شيئاً).
 * - succeeded هو الانتقال الوحيد الذي يحدّث deployments.installed_release_id
 *   وversion ويقيد deployment_release_history — ويستهلك الموافقة ذرّياً
 *   (consumed_at) داخل المعاملة نفسها حتى لا ينجح تقريرا نجاح متسابقان.
 * - الإصدار يجب أن يكون released ولمكون نشر فعلي في هذا التثبيت — لا مسودة
 *   ولا إصدار مسحوب ولا مكون غريب عن التثبيت (IDOR-safe عبر الاعتماد المصادق).
 * الممثل connector — يُسجل Audit عبر logConnector بمعرف التقرير (§4.14).
 */
final class ReportUpdateAction
{
    public function __invoke(Installation $installation, array $payload): array
    {
        /** @var Release|null $release */
        $release = Release::query()->find((string) $payload['release_id']);

        if ($release === null || $release->product_id !== $installation->product_id) {
            throw new ConnectorException(
                ConnectorError::UpdateReleaseUnknown,
                'Update release is unknown for this installation.',
            );
        }

        if ($release->status !== Release::STATUS_RELEASED) {
            throw new ConnectorException(
                ConnectorError::UpdateReleaseUnknown,
                'Update release is not available (status: '.$release->status.').',
            );
        }

        $componentId = (string) $payload['component_id'];

        /** @var Deployment|null $deployment */
        $deployment = Deployment::query()
            ->where('installation_id', $installation->getKey())
            ->where('component_id', $componentId)
            ->where('status', '!=', 'decommissioned')
            ->orderByDesc('created_at')
            ->first();

        if ($deployment === null || $deployment->component_id !== $release->component_id) {
            throw new ConnectorException(
                ConnectorError::UpdateComponentUnknown,
                'Reported component has no active deployment on this installation.',
            );
        }

        $status = (string) $payload['status'];
        $errorSummary = $payload['error_summary'] ?? null;

        if ($errorSummary !== null) {
            $errorSummary = mb_substr((string) $errorSummary, 0, 2000);
        }

        $previousVersion = $deployment->version;

        /** @var array{report: UpdateReport, previous_version: ?string, target_version: string} $result */
        $result = DB::transaction(function () use ($installation, $release, $deployment, $status, $errorSummary, $previousVersion): array {
            $approval = null;

            if ($status !== UpdateReport::STATUS_FAILED) {
                // بداية أو نجاح تحديث → موافقة موثقة إلزامية (لا تثبيت صامت §8-M9)
                /** @var UpdateApproval|null $approval */
                $approval = UpdateApproval::query()
                    ->where('installation_id', $installation->getKey())
                    ->where('release_id', $release->getKey())
                    ->where('status', UpdateApproval::STATUS_APPROVED)
                    ->lockForUpdate()
                    ->orderByDesc('approved_at')
                    ->first();

                if ($approval === null || ! $approval->isUsableForStart()) {
                    throw new ConnectorException(
                        ConnectorError::UpdateNotApproved,
                        'No valid customer approval for this update (no silent installation).',
                    );
                }

                if ($status === UpdateReport::STATUS_SUCCEEDED && $approval->consumed_at !== null) {
                    throw new ConnectorException(
                        ConnectorError::UpdateAlreadyInstalled,
                        'Update already executed for this release.',
                    );
                }

                if ($status === UpdateReport::STATUS_SUCCEEDED) {
                    $succeeded = UpdateReport::query()
                        ->where('installation_id', $installation->getKey())
                        ->where('to_release_id', $release->getKey())
                        ->where('status', UpdateReport::STATUS_SUCCEEDED)
                        ->lockForUpdate()
                        ->exists();

                    if ($succeeded) {
                        throw new ConnectorException(
                            ConnectorError::UpdateAlreadyInstalled,
                            'Update already executed for this release.',
                        );
                    }
                }
            }

            /** @var UpdateReport $report */
            $report = UpdateReport::query()->create([
                'installation_id' => $installation->getKey(),
                'component_id' => $deployment->component_id,
                'from_release_id' => $deployment->installed_release_id,
                'to_release_id' => $release->getKey(),
                'update_approval_id' => $approval?->getKey(),
                'status' => $status,
                'error_summary' => $errorSummary,
                'source' => 'connector',
                'reported_at' => now(),
            ]);

            if ($status === UpdateReport::STATUS_SUCCEEDED && $approval !== null) {
                // استهلاك الموافقة ذرّياً — سباق تقريري نجاح يفشل أحدهما حصراً
                $consumed = UpdateApproval::query()
                    ->whereKey($approval->getKey())
                    ->whereNull('consumed_at')
                    ->update(['consumed_at' => now()]);

                if ($consumed === 0) {
                    throw new ConnectorException(
                        ConnectorError::UpdateAlreadyInstalled,
                        'Update already executed for this release.',
                    );
                }

                // الانتقال الرسمي الوحيد لإصدار النشر — لا تعديل يدوي خارج القناة
                $deployment->forceFill([
                    'installed_release_id' => $release->getKey(),
                    'version' => $release->version,
                ])->save();

                DeploymentReleaseHistory::query()->create([
                    'deployment_id' => $deployment->getKey(),
                    'from_release_id' => $report->from_release_id,
                    'to_release_id' => $release->getKey(),
                    'update_report_id' => $report->getKey(),
                    'changed_at' => now(),
                ]);
            }

            AuditLogger::logConnector('updates.report.'.$status, UpdateReport::class, (string) $report->getKey(), null, [
                'status' => $status,
                'from_version' => $previousVersion,
                'to_version' => $release->version,
            ], [
                'uid' => $installation->uid,
                'release_id' => (string) $release->getKey(),
                'approval_id' => $approval !== null ? (string) $approval->getKey() : null,
                'error_summary' => $errorSummary,
            ]);

            return [
                'report' => $report,
                'previous_version' => $previousVersion,
                'target_version' => $release->version,
            ];
        });

        return [
            'report' => [
                'id' => (string) $result['report']->getKey(),
                'status' => $result['report']->status,
                'component_id' => (string) $result['report']->component_id,
                'release_id' => (string) $result['report']->to_release_id,
            ],
            'previous_version' => $result['previous_version'],
            'target_version' => $result['target_version'],
            'reported_at' => $result['report']->reported_at?->clone()->utc()->toIso8601String(),
        ];
    }
}
