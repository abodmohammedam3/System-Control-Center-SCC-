<?php

namespace Tests\Feature\Monitoring;

use App\Modules\Installations\Models\Installation;
use App\Modules\Licensing\Actions\EvaluateLicenseStatusAction;
use App\Modules\Licensing\Models\License;
use App\Modules\Licensing\Models\LicenseEvent;
use App\Modules\Monitoring\Models\Alert;
use App\Modules\Settings\Services\SettingsRepository;
use App\Modules\Subscriptions\Actions\EvaluateSubscriptionStatusAction;
use App\Modules\Subscriptions\Models\Subscription;
use App\Modules\Subscriptions\Models\SubscriptionEvent;
use Tests\TestCase;

/**
 * تنبيهات التراخيص والاشتراكات — المرحلة M10 (خطة التنفيذ §8-M10، مواصفات
 * البناء §Dashboard: «تنبيهات قبل الانتهاء بـ 30/14/7/1 أيام» للتراخيص
 * والاشتراكات): حدث واحد لكل عتبة بلا تكرار (نمط M4 — SCC-ADR-019 §5)،
 * وتنبيه الانتهاء/السماح بجانب الحدث وAudit.
 */
final class ExpiryAlertsTest extends TestCase
{
    // ─── التراخيص ───────────────────────────────────────────────────────────

    public function test_license_expiry_warning_raises_one_alert_per_threshold(): void
    {
        $installation = Installation::factory()->active()->create();
        // 10 أيام متبقية → عتبتا 30 و14 مستحقات (7 و1 لا)
        $license = License::factory()->expiringIn(10)->create(['installation_id' => $installation->id]);

        app(EvaluateLicenseStatusAction::class)(null, $license);

        $warnings = Alert::query()->where('type', Alert::TYPE_LICENSE_EXPIRY_WARNING)->get();
        $this->assertCount(2, $warnings);
        $this->assertSame(
            [14, 30],
            $warnings->map(fn (Alert $a): int => $a->meta['threshold_days'])->sort()->values()->all(),
        );
        $this->assertSame(Alert::SEVERITY_WARNING, $warnings->first()->severity);
        $this->assertSame((string) $license->id, $warnings->first()->subject_id);
        $this->assertSame((string) $installation->id, $warnings->first()->installation_id);

        // الأحداث والمتنبهات يتوافقان 1:1 (نفس العتبة)
        $this->assertSame(2, LicenseEvent::query()->where('type', 'expiry_warning')->count());

        // إعادة التقييم لا تكرر التنبيهات (عتبة واحدة لكل مستوى)
        app(EvaluateLicenseStatusAction::class)(null, $license->refresh());
        $this->assertCount(2, Alert::query()->where('type', Alert::TYPE_LICENSE_EXPIRY_WARNING)->get());
    }

    public function test_license_grace_entered_raises_alert(): void
    {
        $installation = Installation::factory()->active()->create();
        $license = License::factory()->active()->create([
            'installation_id' => $installation->id,
            'ends_at' => now()->utc()->subDay(),
            'grace_period_days' => 7,
        ]);

        app(EvaluateLicenseStatusAction::class)(null, $license);

        $alert = Alert::query()->where('type', Alert::TYPE_LICENSE_GRACE_ENTERED)->sole();
        $this->assertSame(Alert::SEVERITY_WARNING, $alert->severity);
        $this->assertSame((string) $license->id, $alert->subject_id);
        $this->assertSame('grace', $license->refresh()->status);
    }

    public function test_license_expired_raises_critical_alert(): void
    {
        $installation = Installation::factory()->active()->create();
        $license = License::factory()->active()->create([
            'installation_id' => $installation->id,
            'ends_at' => now()->utc()->subDays(10),
            'grace_period_days' => 2,
        ]);

        app(EvaluateLicenseStatusAction::class)(null, $license);

        $alert = Alert::query()->where('type', Alert::TYPE_LICENSE_EXPIRED)->sole();
        $this->assertSame(Alert::SEVERITY_CRITICAL, $alert->severity);
        $this->assertSame((string) $license->id, $alert->subject_id);
        $this->assertSame((string) $installation->id, $alert->installation_id);
        $this->assertSame('expired', $license->refresh()->status);

        // إعادة التقييم لا تكرر تنبيه الانتهاء — الانتقال يحدث مرة واحدة
        app(EvaluateLicenseStatusAction::class)(null, $license->refresh());
        $this->assertSame(1, Alert::query()->where('type', Alert::TYPE_LICENSE_EXPIRED)->count());
    }

    // ─── الاشتراكات ─────────────────────────────────────────────────────────

    public function test_subscription_expiry_warning_raises_one_alert_per_threshold(): void
    {
        $installation = Installation::factory()->active()->create();
        $subscription = Subscription::factory()->endingIn(10)->create(['installation_id' => $installation->id]);

        app(EvaluateSubscriptionStatusAction::class)(null, $subscription);

        $warnings = Alert::query()->where('type', Alert::TYPE_SUBSCRIPTION_EXPIRY_WARNING)->get();
        $this->assertCount(2, $warnings);
        $this->assertSame(
            [14, 30],
            $warnings->map(fn (Alert $a): int => $a->meta['threshold_days'])->sort()->values()->all(),
        );
        $this->assertSame((string) $installation->id, $warnings->first()->installation_id);
        $this->assertSame(2, SubscriptionEvent::query()->where('type', 'expiry_warning')->count());

        // بلا تكرار عند إعادة التقييم
        app(EvaluateSubscriptionStatusAction::class)(null, $subscription->refresh());
        $this->assertCount(2, Alert::query()->where('type', Alert::TYPE_SUBSCRIPTION_EXPIRY_WARNING)->get());
    }

    public function test_subscription_expiry_thresholds_follow_setting(): void
    {
        SettingsRepository::set('expiry_alert_days', [5]);

        $installation = Installation::factory()->active()->create();
        $subscription = Subscription::factory()->endingIn(10)->create(['installation_id' => $installation->id]);

        app(EvaluateSubscriptionStatusAction::class)(null, $subscription);

        // العتبة 5 فقط مستحقة (10 > 5)
        $this->assertSame(0, Alert::query()->where('type', Alert::TYPE_SUBSCRIPTION_EXPIRY_WARNING)->count());

        $closer = Subscription::factory()->endingIn(4)->create(['installation_id' => $installation->id]);
        app(EvaluateSubscriptionStatusAction::class)(null, $closer);

        $this->assertSame(1, Alert::query()->where('type', Alert::TYPE_SUBSCRIPTION_EXPIRY_WARNING)->count());
        $this->assertSame(5, Alert::query()->where('type', Alert::TYPE_SUBSCRIPTION_EXPIRY_WARNING)->first()->meta['threshold_days']);
    }

    public function test_subscription_expired_raises_critical_alert(): void
    {
        $installation = Installation::factory()->active()->create();
        $subscription = Subscription::factory()->create([
            'installation_id' => $installation->id,
            'status' => 'active',
            'period_end' => now()->utc()->subDays(2),
        ]);

        app(EvaluateSubscriptionStatusAction::class)(null, $subscription);

        $alert = Alert::query()->where('type', Alert::TYPE_SUBSCRIPTION_EXPIRED)->sole();
        $this->assertSame(Alert::SEVERITY_CRITICAL, $alert->severity);
        $this->assertSame((string) $subscription->id, $alert->subject_id);
        $this->assertSame('expired', $subscription->refresh()->status);
    }
}
