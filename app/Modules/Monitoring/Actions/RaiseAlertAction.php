<?php

namespace App\Modules\Monitoring\Actions;

use App\Modules\Installations\Models\Installation;
use App\Modules\Monitoring\Mail\SystemAlertMail;
use App\Modules\Monitoring\Models\Alert;
use App\Modules\Settings\Services\SettingsRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Mail;

/**
 * رفع تنبيه — نقطة الإنشاء الوحيدة لمركز التنبيهات (خطة التنفيذ §8-M10: «تنبيهات»،
 * مواصفات البناء §Monitoring: «تنبيهات داخلية وبريدية عند الانقطاع والعودة»).
 * - التنبيه الداخلي دائماً: صف alerts يظهر في لوحة التحكم وصفحة التنبيهات.
 * - البريد الاختياري: يُرسل حصراً لمستلمي إعداد alert_email_recipients (قائمة مفصولة
 *   بفواصل يديرها مدير المنصة من الإعدادات) — عرف قناة §11: البريد عبر Queue
 *   (نمط M8/M9: Mail::to(...)->queue داخل معاملة المستدعي).
 * - الشدة تُشتق خادمياً من نوع التنبيه (Alert::SEVERITY_BY_TYPE) — لا قرار في الواجهة.
 * - التنبيهات المصدرية مرة واحدة لكل حدث: التحوّل يُلتقط مرة (ConnectionStatusService)
 *   والعتبة تُفحص قبل الإنشاء (EvaluateLicense/SubscriptionStatusAction) — لا تكرار هنا.
 * - لا Lazy Loading: التثبيت يمرر صراحة من المستدعي الذي يملكه أصلاً (§11: لا N+1).
 */
final class RaiseAlertAction
{
    /**
     * @param  array<string, mixed>  $meta  بيانات وصفية للعرض — لا أسرار (§0.1-10)
     */
    public function __invoke(
        string $type,
        string $title,
        string $body,
        ?Model $subject = null,
        array $meta = [],
        ?string $installationId = null,
    ): Alert {
        if ($installationId === null && $subject instanceof Installation) {
            $installationId = (string) $subject->getKey();
        }

        $alert = Alert::query()->create([
            'type' => $type,
            'severity' => Alert::SEVERITY_BY_TYPE[$type] ?? Alert::SEVERITY_INFO,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey() !== null ? (string) $subject->getKey() : null,
            'installation_id' => $installationId,
            'title' => $title,
            'body' => $body,
            'meta' => $meta,
        ]);

        $recipients = $this->recipients();

        if ($recipients !== []) {
            Mail::to($recipients)->queue(new SystemAlertMail($alert));

            $alert->forceFill(['email_queued_at' => now()])->save();
        }

        return $alert;
    }

    /**
     * مستلمو بريد التنبيهات من الإعداد alert_email_recipients — قائمة بريدية
     * مفصولة بفواصل؛ البريد غير الصالح يُتجاهل (الإعداد نص حر يديره مدير المنصة).
     *
     * @return list<string>
     */
    private function recipients(): array
    {
        $raw = (string) SettingsRepository::get('alert_email_recipients', '');

        if (trim($raw) === '') {
            return [];
        }

        $recipients = [];

        foreach (explode(',', $raw) as $email) {
            $email = trim((string) $email);

            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $recipients[] = $email;
            }
        }

        return array_values(array_unique($recipients));
    }
}
