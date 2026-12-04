<?php

namespace App\Modules\Updates\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Models\CustomerContact;
use App\Modules\Installations\Models\Deployment;
use App\Modules\Installations\Models\Installation;
use App\Modules\Releases\Models\Release;
use App\Modules\Releases\Services\Semver;
use App\Modules\Updates\Mail\UpdateApprovalMail;
use App\Modules\Updates\Models\UpdateApproval;
use App\Modules\Updates\Models\UpdateApprovalToken;
use App\Modules\Updates\Services\UpdateApprovalLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * طلب موافقة عميل على تحديث — M9 (خطة التنفيذ §1.3/§4.13/§8-M9: «موافقة العميل
 * شرط قبل التنفيذ»، قرار المستخدم: التحديثات تعرض على العميل ولا تنفذ إلا بعد
 * موافقته). المسار إلزامي واحد: رابط موقّع أحادي الاستخدام يُرسل إلى بريد جهة
 * اتصال العميل (نفس نمط M8 حرفياً).
 * الفحوص الخادمية:
 * - الإصدار منشور (released) — لا طلب موافقة على مسودة أو إصدار مسحوب.
 * - الإصدار يخص مكوناً من منتج التثبيت، ولديه عملية نشر لنفس المكون.
 * - الإصدار أحدث دلالياً من إصدار النشر الحالي (Semver) — لا «تحديث» لنسخة
 *   تساوي الهدف أو أحدث منها.
 * - لا موافقة pending مكررة لنفس (تثبيت، إصدار)؛ ولا موافقة على تحديث منفذ
 *   أصلاً (تقرير succeeded قائم — إعادة التنفيذ تحتاج قراراً جديداً موثقاً).
 * - التثبيت active/maintenance (نفس شروط قابلية الدعم — §0.1-7).
 * - جهة اتصال ببريد إلكتروني (§7.6 نمط M8).
 */
final class RequestUpdateApprovalAction
{
    /** الحالات المسموح طلب تحديث لها — لا تحديثات على تثبيت معلق/منتهي/مؤرشف. */
    private const UPDATABLE_STATUSES = ['active', 'maintenance'];

    public function __invoke(
        User $actor,
        Installation $installation,
        Release $release,
        ?string $ip = null,
        ?string $userAgent = null,
    ): UpdateApproval {
        if ($release->status !== Release::STATUS_RELEASED) {
            throw ValidationException::withMessages([
                'release' => __('updates.release_not_released'),
            ]);
        }

        if ($release->product_id !== $installation->product_id) {
            throw ValidationException::withMessages([
                'release' => __('updates.release_not_in_product'),
            ]);
        }

        if (! in_array($installation->status, self::UPDATABLE_STATUSES, true)) {
            throw ValidationException::withMessages([
                'installation' => __('updates.installation_not_updatable', ['status' => $installation->status]),
            ]);
        }

        /** @var Deployment|null $deployment */
        $deployment = Deployment::query()
            ->where('installation_id', $installation->getKey())
            ->where('component_id', $release->component_id)
            ->where('status', '!=', 'decommissioned')
            ->orderByDesc('created_at')
            ->first();

        if ($deployment === null) {
            throw ValidationException::withMessages([
                'release' => __('updates.no_deployment_for_component'),
            ]);
        }

        if ($deployment->version !== null && Semver::isNewer($release->version, $deployment->version) !== true) {
            throw ValidationException::withMessages([
                'release' => __('updates.version_not_newer', [
                    'current' => $deployment->version,
                    'target' => $release->version,
                ]),
            ]);
        }

        $pendingExists = UpdateApproval::query()
            ->where('installation_id', $installation->getKey())
            ->where('release_id', $release->getKey())
            ->where('status', UpdateApproval::STATUS_PENDING)
            ->exists();

        if ($pendingExists) {
            throw ValidationException::withMessages([
                'release' => __('updates.pending_approval_exists'),
            ]);
        }

        $executed = DB::table('update_reports')
            ->where('installation_id', $installation->getKey())
            ->where('to_release_id', $release->getKey())
            ->where('status', 'succeeded')
            ->exists();

        if ($executed) {
            throw ValidationException::withMessages([
                'release' => __('updates.already_executed'),
            ]);
        }

        // جهة اتصال العميل ذات بريد — نفس ترتيب اختيار M8 (§7.6 يرسل بالبريد)
        $contact = CustomerContact::query()
            ->where('customer_id', $installation->customer_id)
            ->whereNotNull('email')
            ->orderByRaw("CASE type WHEN 'legal' THEN 1 WHEN 'commercial' THEN 2 ELSE 3 END")
            ->orderBy('created_at')
            ->first();

        if ($contact === null) {
            throw ValidationException::withMessages([
                'contact' => __('updates.no_contact_email'),
            ]);
        }

        $ttlHours = UpdateApprovalLinks::approvalTtlHours();

        /** @var UpdateApproval $approval */
        $approval = DB::transaction(function () use ($actor, $installation, $release, $deployment, $contact, $ttlHours, $ip, $userAgent): UpdateApproval {
            /** @var UpdateApproval $approval */
            $approval = UpdateApproval::query()->create([
                'installation_id' => $installation->getKey(),
                'release_id' => $release->getKey(),
                'status' => UpdateApproval::STATUS_PENDING,
                'requested_by' => $actor->getAuthIdentifier(),
                'approval_deadline_at' => now()->addHours($ttlHours),
            ]);

            AuditLogger::log('updates.approval_requested', UpdateApproval::class, (string) $approval->getKey(), null, [
                'status' => UpdateApproval::STATUS_PENDING,
                'approval_deadline_at' => $approval->approval_deadline_at?->clone()->utc()->toIso8601String(),
            ], [
                'installation_uid' => $installation->uid,
                'release_version' => $release->version,
                'current_version' => $deployment->version,
            ], $ip, $userAgent, null, $actor);

            // مسار رابط الموافقة — أحادي الاستخدام، Hash فقط، مهلة الرابط نفسها
            $rawToken = UpdateApprovalLinks::generateRawToken();

            /** @var UpdateApprovalToken $token */
            $token = UpdateApprovalToken::query()->create([
                'approval_id' => $approval->getKey(),
                'token_hash' => UpdateApprovalLinks::hash($rawToken),
                'expires_at' => now()->addHours($ttlHours),
            ]);

            AuditLogger::log('updates.approval_link_issued', UpdateApproval::class, (string) $approval->getKey(), [
                'status' => UpdateApproval::STATUS_PENDING,
            ], [
                'approval_expires_at' => $token->expires_at->clone()->utc()->toIso8601String(),
            ], [
                'installation_uid' => $installation->uid,
                'contact_email' => $contact->email,
            ], $ip, $userAgent, null, $actor);

            // البريد عبر Queue (§11) — الرابط يظهر في البريد حصراً؛ لقناة العرض
            // التجريبية بلا SMTP يوثق مسار النسخ اليدوي في RUNBOOK (نمط ADR-023)
            Mail::to((string) $contact->email)
                ->queue(new UpdateApprovalMail($approval->refresh(), UpdateApprovalLinks::showUrl($approval, $rawToken), (string) $contact->name));

            return $approval;
        });

        return $approval->refresh();
    }
}
