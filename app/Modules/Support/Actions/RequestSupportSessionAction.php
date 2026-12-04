<?php

namespace App\Modules\Support\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Models\CustomerContact;
use App\Modules\Installations\Models\Installation;
use App\Modules\Settings\Services\SettingsRepository;
use App\Modules\Support\Mail\SupportSessionApprovalMail;
use App\Modules\Support\Models\SupportApprovalToken;
use App\Modules\Support\Models\SupportAuthorization;
use App\Modules\Support\Models\SupportSession;
use App\Modules\Support\Services\SupportApprovalLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * طلب جلسة دعم — M8 (خطة التنفيذ §8-M8؛ مواصفات البناء §4.12، §6.4، §7.6):
 * الطريقتان إلزاميتان وفق §4.12:
 * - موافقة لكل جلسة: الجلسة تُنشأ requested ثم تنتقل awaiting_approval مع إصدار
 *   رابط موقّع أحادي الاستخدام يُرسل إلى بريد جهة اتصال العميل (§7.6 مسار الموافقة).
 * - تفويض مسبق (معطّل افتراضياً): عند تمرير تفويض صالح للتثبيت نفسه وبمجموعة
 *   Scopes جزئية منه تنتقل الجلسة مباشرة إلى approved — وكل استخدام يُسجل.
 * كل الفحوص خادمية: حالة التثبيت، نشاط الموظف، Scopes مغلقة، حدود المدة.
 */
final class RequestSupportSessionAction
{
    /** الحالات المسموح طلب دعم لها — لا جلسات على تثبيت معلق/منتهي/مؤرشف (§0.1-7). */
    private const SUPPORTABLE_STATUSES = ['active', 'maintenance'];

    public function __invoke(
        User $actor,
        Installation $installation,
        int|string $agentId,
        array $scopes,
        string $reason,
        int $durationMin,
        ?string $authorizationId = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): SupportSession {
        // Scopes مغلقة — أي نطاق خارج القائمة يرفض بغض النظر عن التفويض (§7.6)
        $scopes = array_values(array_unique(array_map(strval(...), $scopes)));

        if ($scopes === [] || array_diff($scopes, SupportSession::SCOPES) !== []) {
            throw ValidationException::withMessages([
                'scopes' => __('support.invalid_scopes'),
            ]);
        }

        /** @var User|null $agent */
        $agent = User::query()->find($agentId);

        if ($agent === null || ! $agent->isActive()) {
            throw ValidationException::withMessages([
                'agent_id' => __('support.agent_not_active'),
            ]);
        }

        $maxMinutes = max(15, (int) SettingsRepository::get('support_session_max_min', 480));
        $durationMin = (int) $durationMin;

        if ($durationMin < 15 || $durationMin > $maxMinutes) {
            throw ValidationException::withMessages([
                'duration' => __('support.duration_out_of_range', ['max' => $maxMinutes]),
            ]);
        }

        if (! in_array($installation->status, self::SUPPORTABLE_STATUSES, true)) {
            throw ValidationException::withMessages([
                'installation' => __('support.installation_not_supportable', ['status' => $installation->status]),
            ]);
        }

        $authorization = null;

        if ($authorizationId !== null && $authorizationId !== '') {
            // التفويض المسبق معطّل افتراضياً — محاولة استخدامه والأصل معطل ترفض خادمياً (§3)
            if (! (bool) SettingsRepository::get('support_preauthorization_enabled', false)) {
                throw ValidationException::withMessages([
                    'authorization' => __('support.preauthorization_disabled'),
                ]);
            }

            /** @var SupportAuthorization|null $authorization */
            $authorization = SupportAuthorization::query()->find($authorizationId);

            if ($authorization === null
                || ! $authorization->isUsable()
                || $authorization->installation_id !== $installation->getKey()
                || array_diff($scopes, $authorization->scopes ?? []) !== []) {
                throw ValidationException::withMessages([
                    'authorization' => __('support.authorization_not_usable'),
                ]);
            }
        }

        // جهة اتصال العميل ذات بريد — مطلوبة لمسار رابط الموافقة (§7.6 يرسل بالبريد)
        $contact = null;

        if ($authorization === null) {
            $contact = CustomerContact::query()
                ->where('customer_id', $installation->customer_id)
                ->whereNotNull('email')
                ->orderByRaw("CASE type WHEN 'legal' THEN 1 WHEN 'commercial' THEN 2 ELSE 3 END")
                ->orderBy('created_at')
                ->first();

            if ($contact === null) {
                throw ValidationException::withMessages([
                    'contact' => __('support.no_contact_email'),
                ]);
            }
        }

        $ttlHours = SupportApprovalLinks::approvalTtlHours();

        $session = DB::transaction(function () use ($actor, $installation, $agent, $scopes, $reason, $durationMin, $authorization, $contact, $ttlHours, $ip, $userAgent): SupportSession {
            /** @var SupportSession $session */
            $session = SupportSession::query()->create([
                'installation_id' => $installation->getKey(),
                'requested_by' => $actor->getAuthIdentifier(),
                'agent_id' => $agent->getAuthIdentifier(),
                'status' => SupportSession::STATUS_REQUESTED,
                'scopes' => $scopes,
                'reason' => $reason,
                'requested_duration_min' => $durationMin,
            ]);

            AuditLogger::log('support.session.requested', SupportSession::class, (string) $session->getKey(), null, [
                'status' => SupportSession::STATUS_REQUESTED,
                'scopes' => $scopes,
                'requested_duration_min' => $durationMin,
            ], [
                'installation_uid' => $installation->uid,
                'agent_id' => $agent->getAuthIdentifier(),
                'via' => $authorization !== null ? SupportSession::VIA_PREAUTHORIZATION : SupportSession::VIA_APPROVAL_LINK,
            ], $ip, $userAgent, null, $actor);

            if ($authorization !== null) {
                // مسار التفويض المسبق: requested → approved مباشرة — كل استخدام موثق (§4.12)
                $session->forceFill([
                    'status' => SupportSession::STATUS_APPROVED,
                    'approved_via' => SupportSession::VIA_PREAUTHORIZATION,
                    'support_authorization_id' => $authorization->getKey(),
                    'approved_at' => now(),
                    'approval_deadline_at' => now()->addHours($ttlHours),
                ])->save();

                AuditLogger::log('support.session.approved', SupportSession::class, (string) $session->getKey(), [
                    'status' => SupportSession::STATUS_REQUESTED,
                ], [
                    'status' => SupportSession::STATUS_APPROVED,
                    'approved_via' => SupportSession::VIA_PREAUTHORIZATION,
                    'authorization_id' => $authorization->getKey(),
                ], [
                    'installation_uid' => $installation->uid,
                    'authorization_ref' => $authorization->created_by_customer_ref,
                ], $ip, $userAgent, null, $actor);

                return $session;
            }

            // مسار رابط الموافقة: requested → awaiting_approval مع رمز أحادي الاستخدام
            $rawToken = SupportApprovalLinks::generateRawToken();

            /** @var SupportApprovalToken $token */
            $token = SupportApprovalToken::query()->create([
                'session_id' => $session->getKey(),
                'token_hash' => SupportApprovalLinks::hash($rawToken),
                'expires_at' => now()->addHours($ttlHours),
            ]);

            $session->forceFill([
                'status' => SupportSession::STATUS_AWAITING_APPROVAL,
                'approval_deadline_at' => $token->expires_at,
            ])->save();

            AuditLogger::log('support.session.link_issued', SupportSession::class, (string) $session->getKey(), [
                'status' => SupportSession::STATUS_REQUESTED,
            ], [
                'status' => SupportSession::STATUS_AWAITING_APPROVAL,
                'approval_expires_at' => $token->expires_at->clone()->utc()->toIso8601String(),
            ], [
                'installation_uid' => $installation->uid,
                'contact_email' => $contact->email,
            ], $ip, $userAgent, null, $actor);

            // البريد عبر Queue (§11) — الرابط يظهر في البريد حصراً؛ لقناة العرض
            // التجريبية بلا SMTP يوثق مسار النسخ اليدوي في RUNBOOK (ADR-023)
            Mail::to((string) $contact->email)
                ->queue(new SupportSessionApprovalMail($session->refresh(), SupportApprovalLinks::showUrl($session, $rawToken), (string) $contact->name));

            return $session;
        });

        return $session->refresh();
    }
}
