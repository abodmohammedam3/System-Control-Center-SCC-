<?php

namespace App\Modules\Support\Actions;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Installations\Models\Installation;
use App\Modules\Settings\Services\SettingsRepository;
use App\Modules\Support\Models\SupportAuthorization;
use App\Modules\Support\Models\SupportSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * إنشاء تفويض مسبق — M8 (خطة التنفيذ §4.12؛ مواصفات البناء §3):
 * يمنح العميل تفويضاً لتثبيت محدد بمجموعة جزئية من Scopes المغلقة ومدة محددة،
 * مع مرجع موثق لجهة العميل المانحة. «معطّل افتراضياً» (§3) — الإعداد
 * support_preauthorization_enabled=false يمنع الإنشاء والاستخدام معاً خادمياً.
 */
final class CreateSupportAuthorizationAction
{
    public function __invoke(
        User $actor,
        Installation $installation,
        array $scopes,
        \DateTimeInterface $validUntil,
        string $customerRef,
        ?string $notes = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): SupportAuthorization {
        if (! (bool) SettingsRepository::get('support_preauthorization_enabled', false)) {
            throw ValidationException::withMessages([
                'authorization' => __('support.preauthorization_disabled'),
            ]);
        }

        $scopes = array_values(array_unique(array_map(strval(...), $scopes)));

        if ($scopes === [] || array_diff($scopes, SupportSession::SCOPES) !== []) {
            throw ValidationException::withMessages([
                'scopes' => __('support.invalid_scopes'),
            ]);
        }

        if ($validUntil->getTimestamp() <= now()->getTimestamp()) {
            throw ValidationException::withMessages([
                'valid_until' => __('support.valid_until_past'),
            ]);
        }

        $customerRef = trim($customerRef);

        if ($customerRef === '' || mb_strlen($customerRef) > 191) {
            throw ValidationException::withMessages([
                'created_by_customer_ref' => __('support.customer_ref_required'),
            ]);
        }

        return DB::transaction(function () use ($actor, $installation, $scopes, $validUntil, $customerRef, $notes, $ip, $userAgent): SupportAuthorization {
            /** @var SupportAuthorization $authorization */
            $authorization = SupportAuthorization::query()->create([
                'installation_id' => $installation->getKey(),
                'scopes' => $scopes,
                'valid_until' => $validUntil,
                'created_by_customer_ref' => $customerRef,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'created_by' => $actor->getAuthIdentifier(),
            ]);

            AuditLogger::log('support.authorization.created', SupportAuthorization::class, (string) $authorization->getKey(), null, [
                'scopes' => $scopes,
                'valid_until' => $validUntil->format('Y-m-d\TH:i:sP'),
                'created_by_customer_ref' => $customerRef,
            ], [
                'installation_uid' => $installation->uid,
            ], $ip, $userAgent, null, $actor);

            return $authorization;
        });
    }
}
